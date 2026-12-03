<?php

namespace ByJG\JinjaPhp\Evaluator;

use ByJG\JinjaPhp\Exception\TemplateParseException;
use ByJG\JinjaPhp\Undefined\UndefinedInterface;

/**
 * Base abstract evaluator with common functionality
 */
abstract class AbstractEvaluator implements EvaluatorInterface
{
    /**
     * @var EvaluatorChain The evaluator chain
     */
    protected EvaluatorChain $evaluatorChain;

    /**
     * @param EvaluatorChain $evaluatorChain The evaluator chain
     */
    public function __construct(EvaluatorChain $evaluatorChain)
    {
        $this->evaluatorChain = $evaluatorChain;
    }

    /**
     * Replaces each quoted string with a placeholder, so operators inside a string are not matched.
     *
     * @param string $content The content to mask
     * @param array<string, string> $quoteMap Receives the placeholders and the strings they replace
     * @return string The content with placeholders
     */
    private function maskQuotes(string $content, array &$quoteMap): string
    {
        $quoteMap = [];
        return (string)preg_replace_callback('/([\'"])(.*?)\1/', function($matches) use (&$quoteMap) {
            $placeholder = '___QUOTED_' . count($quoteMap) . '___';
            $quoteMap[$placeholder] = $matches[0];
            return $placeholder;
        }, $content);
    }

    protected function getWorkingContent(string $content): string
    {
        $quoteMap = [];
        return $this->maskQuotes(trim($content), $quoteMap);
    }

    /**
     * Splits the content by a pattern, ignoring matches inside quoted strings
     *
     * @param string $pattern The preg_split pattern
     * @param string $content The content to split
     * @param int $flags The preg_split flags
     * @return string[] The parts, with the quoted strings restored
     */
    protected function splitOutsideQuotes(string $pattern, string $content, int $flags = 0): array
    {
        $quoteMap = [];
        $parts = preg_split($pattern, $this->maskQuotes($content, $quoteMap), -1, $flags);
        return array_map(fn(string $part): string => strtr($part, $quoteMap), $parts === false ? [] : $parts);
    }

    /**
     * Helper method to evaluate a value through the chain
     *
     * @param string $content The content to evaluate
     * @param array $variables The variables context
     * @param UndefinedInterface|null $undefined The strategy for handling undefined variables
     * @return mixed The evaluated result
     * @throws TemplateParseException
     */
    protected function evaluateValue(string $content, array $variables, ?UndefinedInterface $undefined = null): mixed
    {
        return $this->evaluatorChain->evaluate($content, $variables, $undefined);
    }

    /**
     * Evaluates the final PHP expression
     *
     * @param mixed $valueToEvaluate The value to evaluate
     * @return mixed The evaluated result
     */
    protected function evalPhpExpression(mixed $valueToEvaluate): mixed
    {
        // Return boolean values directly
        if (is_bool($valueToEvaluate)) {
            return $valueToEvaluate;
        }

        // Arrays should be returned as is
        if (is_array($valueToEvaluate)) {
            return $valueToEvaluate;
        }

        // Use PHP's eval function to evaluate the final expression
        return eval("return $valueToEvaluate;");
    }

    /**
     * Adds slashes to a string
     *
     * @param string $value The value to escape
     *
     * @return null|string The escaped value
     */
    protected function addSlashes(string $value): string|null
    {
        return preg_replace('/([\'\\\\])/', '\\\\$1', $value);
    }
} 