<?php

namespace App\Domain\Payroll\Strategies;

use App\Models\StatutoryComponent;
use InvalidArgumentException;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;

class StrategyResolver
{
    public function __construct(private ExpressionLanguage $expression) {}

    public function for(string $strategy): StatutoryStrategy
    {
        return match ($strategy) {
            StatutoryComponent::STRATEGY_FLAT => new FlatAmountStrategy,
            StatutoryComponent::STRATEGY_PERCENTAGE => new PercentageStrategy,
            StatutoryComponent::STRATEGY_PROGRESSIVE => new ProgressiveBracketsStrategy,
            StatutoryComponent::STRATEGY_TIERED_CAP => new TieredCapStrategy,
            StatutoryComponent::STRATEGY_FORMULA => new FormulaStrategy($this->expression),
            default => throw new InvalidArgumentException("Unknown statutory strategy [{$strategy}]."),
        };
    }
}
