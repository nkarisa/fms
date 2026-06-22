<?php

namespace App\Domain\Payroll\Strategies;

use App\Models\StatutoryComponent;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;

/**
 * Escape hatch for unusual rules: a sandboxed expression evaluated against the
 * base (and the supplied params). Uses symfony/expression-language — never eval.
 */
class FormulaStrategy implements StatutoryStrategy
{
    public function __construct(private ExpressionLanguage $expression) {}

    public function compute(string $base, StatutoryComponent $component): string
    {
        $formula = (string) $component->param('formula', '0');

        $value = $this->expression->evaluate($formula, [
            'base' => (float) $base,
            'params' => $component->params ?? [],
        ]);

        return number_format((float) $value, 2, '.', '');
    }
}
