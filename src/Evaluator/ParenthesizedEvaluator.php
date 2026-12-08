<?php

namespace ByJG\JinjaPhp\Evaluator;

use ByJG\JinjaPhp\Exception\TemplateParseException;
use ByJG\JinjaPhp\Undefined\UndefinedInterface;
use Override;

/**
 * Evaluator for parenthesized expressions like (x + y)
 */
class ParenthesizedEvaluator extends AbstractEvaluator
{
    /**
     * {@inheritdoc}
     */
    #[Override]
    public function canEvaluate(string $content): bool
    {
        // Only an expression that is a single group in parentheses: "(a + b)", not "(a + b) * c"
        return str_starts_with(trim($content), '(')
            && preg_match('/^___GROUP_\d+___$/', $this->getWorkingContent($content)) === 1;
    }
    
    /**
     * {@inheritdoc}
     * @throws TemplateParseException
     */
    #[Override]
    public function evaluate(string $content, array $variables, ?UndefinedInterface $undefined = null): mixed
    {
        // The value of the inner expression is the result. It is never put back into the
        // expression as text, so a value from the context is not parsed again.
        return $this->evaluateValue(substr(trim($content), 1, -1), $variables, $undefined);
    }
} 