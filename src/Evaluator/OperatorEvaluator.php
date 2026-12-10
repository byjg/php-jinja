<?php

namespace ByJG\JinjaPhp\Evaluator;

use ByJG\JinjaPhp\Exception\TemplateParseException;
use ByJG\JinjaPhp\Undefined\UndefinedInterface;
use Override;

/**
 * Evaluator for expressions with operators (math, comparison, logic, 'in' check)
 */
class OperatorEvaluator extends AbstractEvaluator
{
    private const OPERATORS = '/( in |<=|>=|==|!=|<>|\*\*|&&|\|\|| and | or |[\+\-\/\*\%\<\>])/';

    /**
     * {@inheritdoc}
     */
    #[Override]
    public function canEvaluate(string $content): bool
    {
        return preg_match(self::OPERATORS, $this->getWorkingContent($content)) === 1;
    }
    
    /**
     * {@inheritdoc}
     * @throws TemplateParseException
     */
    #[Override]
    public function evaluate(string $content, array $variables, ?UndefinedInterface $undefined = null): mixed
    {
        // Split by operators, but not inside quoted strings or groups
        $parts = $this->splitTopLevel(self::OPERATORS, $content, PREG_SPLIT_DELIM_CAPTURE);

        // The operands are data: they are kept as values and the PHP code only refers to them
        // ($operands[0] == $operands[1]). No operand is ever written into the code.
        $operands = [$this->evaluateValue(trim($parts[0]), $variables, $undefined)];
        $operators = [];
        for ($i = 1; $i < count($parts); $i = $i + 2) {
            $operator = trim($parts[$i]);
            $next = $this->evaluateValue(trim($parts[$i + 1]), $variables, $undefined);
            $last = count($operands) - 1;

            // Two arrays joined with + are merged
            if ($operator === "+" && is_array($operands[$last]) && is_array($next)) {
                $operands[$last] = array_merge($operands[$last], $next);
                continue;
            }

            // 'in' checks a value in an array or a substring in a string
            if ($operator === "in") {
                $operands[$last] = match (true) {
                    is_array($next) => in_array($operands[$last], $next),
                    is_string($next) => str_contains($next, (string)$operands[$last]),
                    default => throw new TemplateParseException("The right side of 'in' must be an array or a string"),
                };
                continue;
            }

            $operators[] = match ($operator) {
                "and" => "&&",
                "or" => "||",
                default => $operator,
            };
            $operands[] = $next;
        }

        $code = '$operands[0]';
        foreach ($operators as $index => $operator) {
            $code .= " $operator \$operands[" . ($index + 1) . "]";
        }

        return $this->evalOperation($code, $operands);
    }
} 