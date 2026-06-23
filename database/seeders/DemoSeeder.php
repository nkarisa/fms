<?php

namespace Database\Seeders;

use App\Domain\Accounting\JournalLineInput;
use App\Domain\Accounting\PostJournal;
use App\Domain\Accounting\PostJournalData;
use App\Domain\Approvals\BuildDefaultWorkflow;
use App\Domain\Approvals\SubmitForApproval;
use App\Domain\Dashboard\BuildDashboardSnapshot;
use App\Domain\Payroll\BuildStatutoryRegime;
use App\Domain\Payroll\RunPayroll;
use App\Domain\Payroll\RunPayrollData;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\ApprovalWorkflow;
use App\Models\Budget;
use App\Models\CostCenter;
use App\Models\Country;
use App\Models\Employee;
use App\Models\Entity;
use App\Models\ExchangeRate;
use App\Models\FiscalYear;
use App\Models\Fund;
use App\Models\Journal;
use App\Models\Jurisdiction;
use App\Models\Organisation;
use App\Models\PayrollRun;
use App\Models\StorageBackendConfig;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

/**
 * Demo data for exercising the API in Postman: an organisation with HQ + two
 * church locations, chart of accounts, funds, fiscal periods, approval workflow,
 * Uganda & Kenya payroll regimes, cost centers, employees, sample postings, a
 * pending approval, a payroll run and a dashboard snapshot.
 */
class DemoSeeder extends Seeder
{
    /** @var array<string, Account> */
    private array $accounts = [];

    public function run(): void
    {
        $this->call(ReferenceDataSeeder::class);

        $org = Organisation::firstOrCreate(
            ['name' => 'Grace Church International'],
            ['base_currency_code' => 'USD', 'is_active' => true],
        );

        $this->seedExchangeRates();
        $this->seedAccounts($org);
        $this->seedFunds($org);

        [, $officer] = $this->seedUsersAndWorkflow($org);

        $this->seedStatutoryRegimes($org);
        // Re-resolve created statutory accounts into the map.
        $this->loadAccounts($org);

        $hq = $this->entity($org, 'HQ', Entity::TYPE_HQ, 'USD', null, null);
        $kampala = $this->entity($org, 'KLA', Entity::TYPE_LOCATION, 'UGX', 'UG', $hq);
        $nairobi = $this->entity($org, 'NBO', Entity::TYPE_LOCATION, 'KES', 'KE', $hq);

        foreach ([$hq, $kampala, $nairobi] as $entity) {
            $this->seedFiscalYear($entity);
        }

        $this->seedCostCenters($kampala);
        $this->seedEmployees($kampala, $nairobi);
        $this->seedStorageBackend();

        if (Journal::query()->where('entity_id', $kampala->id)->where('type', '!=', 'payroll')->doesntExist()) {
            $this->seedTransactions($kampala, $officer);
        }
        if (PayrollRun::where('entity_id', $kampala->id)->doesntExist()) {
            $this->seedPayroll($kampala);
        }

        app(BuildDashboardSnapshot::class)->forEntity($kampala, '2026-06-30');

        $this->command?->info('Demo data ready. Login: admin@fms.test / password (approver), officer@fms.test / password (originator).');
    }

    private function seedExchangeRates(): void
    {
        $rates = [
            ['UGX', 'closing', '3800'], ['UGX', 'average', '3750'], ['UGX', 'transaction', '3780'],
            ['KES', 'closing', '130'], ['KES', 'average', '129'], ['KES', 'transaction', '129.5'],
        ];
        foreach ($rates as [$quote, $type, $rate]) {
            ExchangeRate::updateOrCreate(
                ['base_currency_code' => 'USD', 'quote_currency_code' => $quote, 'rate_type' => $type, 'effective_date' => '2026-01-01'],
                ['rate' => $rate, 'source' => 'manual'],
            );
        }
    }

    private function seedAccounts(Organisation $org): void
    {
        $defs = [
            ['1000', 'Cash', Account::TYPE_ASSET],
            ['1010', 'Bank', Account::TYPE_ASSET],
            ['1100', 'Due from Related Entities', Account::TYPE_ASSET],
            ['1500', 'Equipment', Account::TYPE_ASSET],
            ['1590', 'Accumulated Depreciation', Account::TYPE_ASSET],
            ['2000', 'Accounts Payable', Account::TYPE_LIABILITY],
            ['2100', 'Net Pay Payable', Account::TYPE_LIABILITY],
            ['2300', 'Due to Related Entities', Account::TYPE_LIABILITY],
            ['3000', 'Accumulated Fund', Account::TYPE_NET_ASSETS],
            ['4000', 'Offerings', Account::TYPE_REVENUE],
            ['4010', 'Tithes', Account::TYPE_REVENUE],
            ['4900', 'Gain/Loss on Disposal', Account::TYPE_REVENUE],
            ['5000', 'Salaries Expense', Account::TYPE_EXPENSE],
            ['5100', 'Venue Hire', Account::TYPE_EXPENSE],
            ['5500', 'Depreciation Expense', Account::TYPE_EXPENSE],
        ];
        foreach ($defs as [$code, $name, $type]) {
            Account::firstOrCreate(
                ['organisation_id' => $org->id, 'code' => $code],
                ['name' => $name, 'type' => $type, 'normal_balance' => Account::normalBalanceFor($type), 'is_postable' => true],
            );
        }
        $this->loadAccounts($org);
    }

    private function loadAccounts(Organisation $org): void
    {
        $this->accounts = Account::where('organisation_id', $org->id)->get()->keyBy('code')->all();
    }

    private function seedFunds(Organisation $org): void
    {
        $funds = [
            ['GEN', 'General Fund', Fund::TYPE_UNRESTRICTED],
            ['BLD', 'Building Fund', Fund::TYPE_RESTRICTED],
            ['MIS', 'Missions Fund', Fund::TYPE_DESIGNATED],
        ];
        foreach ($funds as [$code, $name, $type]) {
            Fund::firstOrCreate(
                ['organisation_id' => $org->id, 'code' => $code],
                ['name' => $name, 'fund_type' => $type],
            );
        }
    }

    private function seedStatutoryRegimes(Organisation $org): void
    {
        if (Jurisdiction::whereHas('country', fn ($q) => $q->where('iso2', 'UG'))->whereHas('profiles')->doesntExist()) {
            app(BuildStatutoryRegime::class)->uganda($org);
            app(BuildStatutoryRegime::class)->ugandaReturn();
        }
        if (Jurisdiction::whereHas('country', fn ($q) => $q->where('iso2', 'KE'))->whereHas('profiles')->doesntExist()) {
            app(BuildStatutoryRegime::class)->kenya($org);
        }
    }

    private function seedUsersAndWorkflow(Organisation $org): array
    {
        if (ApprovalWorkflow::where('organisation_id', $org->id)->where('record_type', 'journal')->doesntExist()) {
            app(BuildDefaultWorkflow::class)->forOrganisation($org); // creates roles + workflow
        }
        // Ensure the approval roles exist even if the workflow was already built.
        foreach ([BuildDefaultWorkflow::ROLE_LOCATION_HEAD, BuildDefaultWorkflow::ROLE_TREASURER, BuildDefaultWorkflow::ROLE_HQ_FINAL] as $role) {
            Role::findOrCreate($role);
        }

        $admin = User::updateOrCreate(['email' => 'admin@fms.test'], ['name' => 'FMS Admin', 'password' => Hash::make('password')]);
        $officer = User::updateOrCreate(['email' => 'officer@fms.test'], ['name' => 'Finance Officer', 'password' => Hash::make('password')]);

        // Give the admin every approval role so one login can clear the chain.
        foreach ([BuildDefaultWorkflow::ROLE_LOCATION_HEAD, BuildDefaultWorkflow::ROLE_TREASURER, BuildDefaultWorkflow::ROLE_HQ_FINAL] as $role) {
            $admin->assignRole($role);
        }

        return [$admin, $officer];
    }

    private function entity(Organisation $org, string $code, string $type, string $currency, ?string $countryIso, ?Entity $parent): Entity
    {
        return Entity::firstOrCreate(
            ['organisation_id' => $org->id, 'code' => $code],
            [
                'parent_id' => $parent?->id,
                'type' => $type,
                'name' => match ($code) {
                    'HQ' => 'Headquarters', 'KLA' => 'Kampala Church', 'NBO' => 'Nairobi Church', default => $code
                },
                'transacting_currency_code' => $currency,
                'country_id' => $countryIso ? Country::where('iso2', $countryIso)->value('id') : null,
            ],
        );
    }

    private function seedFiscalYear(Entity $entity): void
    {
        $fy = FiscalYear::firstOrCreate(
            ['entity_id' => $entity->id, 'name' => 'FY2026'],
            ['start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => FiscalYear::STATUS_OPEN],
        );
        for ($m = 1; $m <= 12; $m++) {
            $start = sprintf('2026-%02d-01', $m);
            AccountingPeriod::firstOrCreate(
                ['fiscal_year_id' => $fy->id, 'name' => sprintf('2026-%02d', $m)],
                ['start_date' => $start, 'end_date' => date('Y-m-t', strtotime($start)), 'status' => AccountingPeriod::STATUS_OPEN],
            );
        }
    }

    private function seedCostCenters(Entity $kampala): void
    {
        $fy = FiscalYear::where('entity_id', $kampala->id)->first();
        $conference = CostCenter::firstOrCreate(
            ['entity_id' => $kampala->id, 'code' => 'CONF'],
            ['name' => 'Inerman Conference', 'type' => CostCenter::TYPE_PROJECT, 'status' => CostCenter::STATUS_ACTIVE],
        );
        CostCenter::firstOrCreate(
            ['entity_id' => $kampala->id, 'code' => 'FDO'],
            ['name' => 'Family Day Out', 'type' => CostCenter::TYPE_PROJECT, 'status' => CostCenter::STATUS_ACTIVE],
        );
        CostCenter::firstOrCreate(
            ['entity_id' => $kampala->id, 'code' => 'OPS'],
            ['name' => 'Operations', 'type' => CostCenter::TYPE_PERMANENT, 'status' => CostCenter::STATUS_ACTIVE],
        );
        Budget::firstOrCreate(
            ['cost_center_id' => $conference->id, 'fiscal_year_id' => $fy->id],
            ['amount' => '1000000.00'],
        );
    }

    private function seedEmployees(Entity $kampala, Entity $nairobi): void
    {
        Employee::firstOrCreate(['entity_id' => $kampala->id, 'code' => 'EMP-001'], ['first_name' => 'Mary', 'last_name' => 'Nakato', 'gross_salary' => '1000000.00', 'hire_date' => '2026-01-01', 'status' => Employee::STATUS_ACTIVE]);
        Employee::firstOrCreate(['entity_id' => $kampala->id, 'code' => 'EMP-002'], ['first_name' => 'John', 'last_name' => 'Okello', 'gross_salary' => '600000.00', 'hire_date' => '2026-01-01', 'status' => Employee::STATUS_ACTIVE]);
        Employee::firstOrCreate(['entity_id' => $nairobi->id, 'code' => 'EMP-101'], ['first_name' => 'Grace', 'last_name' => 'Wanjiru', 'gross_salary' => '120000.00', 'hire_date' => '2026-01-01', 'status' => Employee::STATUS_ACTIVE]);
    }

    private function seedStorageBackend(): void
    {
        StorageBackendConfig::firstOrCreate(
            ['name' => 'Local Disk'],
            ['driver' => StorageBackendConfig::DRIVER_LOCAL, 'settings' => ['root' => storage_path('app/documents')], 'is_active' => true],
        );
    }

    private function seedTransactions(Entity $kampala, User $officer): void
    {
        $post = fn (array $lines, string $date, string $desc) => app(PostJournal::class)->handle(new PostJournalData(
            entity: $kampala, journalDate: $date, description: $desc, lines: $lines,
        ));

        $conference = CostCenter::where('entity_id', $kampala->id)->where('code', 'CONF')->value('id');

        $post([
            new JournalLineInput(accountId: $this->accounts['1000']->id, debit: '5000000'),
            new JournalLineInput(accountId: $this->accounts['4000']->id, credit: '5000000'),
        ], '2026-06-07', 'Sunday offering');

        $post([
            new JournalLineInput(accountId: $this->accounts['1000']->id, debit: '2000000'),
            new JournalLineInput(accountId: $this->accounts['4010']->id, credit: '2000000'),
        ], '2026-06-14', 'Tithes');

        $post([
            new JournalLineInput(accountId: $this->accounts['5100']->id, debit: '800000', costCenterId: $conference),
            new JournalLineInput(accountId: $this->accounts['1000']->id, credit: '800000'),
        ], '2026-06-20', 'Conference venue hire');

        // A draft journal submitted for approval — appears in the admin's inbox.
        $draft = app(PostJournal::class)->draft(new PostJournalData(
            entity: $kampala, journalDate: '2026-06-21', description: 'Pending: PA system hire',
            lines: [
                new JournalLineInput(accountId: $this->accounts['5100']->id, debit: '300000', costCenterId: $conference),
                new JournalLineInput(accountId: $this->accounts['1000']->id, credit: '300000'),
            ],
        ));
        app(SubmitForApproval::class)->handle($draft, $officer);
    }

    private function seedPayroll(Entity $kampala): void
    {
        app(RunPayroll::class)->handle(new RunPayrollData(
            entity: $kampala,
            periodDate: '2026-06-01',
            salariesExpenseAccountId: $this->accounts['5000']->id,
            netPayPayableAccountId: $this->accounts['2100']->id,
        ));
    }
}
