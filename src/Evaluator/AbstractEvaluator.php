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
     * A quoted string. A backslash escapes the next character.
     */
    private const QUOTED = '/"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'/s';

    /**
     * A balanced group in parentheses or brackets, after the quoted strings are masked.
     */
    private const GROUP = '/(?<p>\((?:[^()\[\]]++|(?&p)|(?&b))*\))|(?<b>\[(?:[^()\[\]]++|(?&p)|(?&b))*\])/';

    /**
     * Replaces each quoted string, and each group in parentheses or brackets, with a placeholder.
     * What is left is the top level of the expression, so an operator inside a string or a group
     * is not matched.
     *
     * @param string $content The content to mask
     * @param array<string, string> $quoteMap Receives the placeholders of the quoted strings
     * @param array<string, string> $groupMap Receives the placeholders of the groups
     * @return string The content with placeholders
     */
    private function mask(string $content, array &$quoteMap, array &$groupMap): string
    {
        $quoteMap = [];
        $groupMap = [];
        $content = (string)preg_replace_callback(self::QUOTED, function ($matches) use (&$quoteMap) {
            $placeholder = '___QUOTED_' . count($quoteMap) . '___';
            $quoteMap[$placeholder] = $matches[0];
            return $placeholder;
        }, $content);
        return (string)preg_replace_callback(self::GROUP, function ($matches) use (&$groupMap) {
            $placeholder = '___GROUP_' . count($groupMap) . '___';
            $groupMap[$placeholder] = $matches[0];
            return $placeholder;
        }, $content);
    }

    /**
     * The top level of the expression: quoted strings and groups are replaced with placeholders.
     */
    protected function getWorkingContent(string $content): string
    {
        $quoteMap = [];
        $groupMap = [];
        return $this->mask(trim($content), $quoteMap, $groupMap);
    }

    /**
     * Splits the content by a pattern at the top level only: a match inside a quoted string or
     * inside a group in parentheses or brackets is ignored.
     *
     * @param string $pattern The preg_split pattern
     * @param string $content The content to split
     * @param int $flags The preg_split flags
     * @return string[] The parts, with the quoted strings and the groups restored
     */
    protected function splitTopLevel(string $pattern, string $content, int $flags = 0): array
    {
        $quoteMap = [];
        $groupMap = [];
        $parts = preg_split($pattern, $this->mask($content, $quoteMap, $groupMap), -1, $flags);
        return array_map(
            fn(string $part): string => strtr(strtr($part, $groupMap), $quoteMap),
            $parts === false ? [] : $parts
        );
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