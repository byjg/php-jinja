<?php

namespace ByJG\JinjaPhp\Evaluator;

use ByJG\JinjaPhp\Undefined\UndefinedInterface;
use Override;

/**
 * Evaluator for literal values (strings, numbers, booleans)
 */
class LiteralEvaluator extends AbstractEvaluator
{
    /**
     * {@inheritdoc}
     */
    #[Override]
    public function canEvaluate(string $content): bool
    {
        // A single string, number or boolean literal, and nothing else
        return preg_match('/^___QUOTED_0___$/', $this->getWorkingContent($content)) === 1 ||
            is_numeric($content) ||
            $content === "true" ||
            $content === "false";
    }
    
    /**
     * {@inheritdoc}
     */
    #[Override]
    public function evaluate(string $content, array $variables, ?UndefinedInterface $undefined = null): mixed
    {
        // The literal is read, never executed
        if ($content === "true" || $content === "false") {
            return $content === "true";
        }

        if (is_numeric($content)) {
            return preg_match('/^[+-]?\d+$/', $content) === 1 ? (int)$content : (float)$content;
        }

        $value = substr($content, 1, -1);
        if ($content[0] === "'") {
            // As PHP reads a single-quoted string: only \' and \\ are escapes
            return strtr($value, ["\\'" => "'", "\\\\" => "\\"]);
        }

        // As PHP reads a double-quoted string, without the variable interpolation
        return stripcslashes($value);
    }
} 