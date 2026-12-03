<?php

namespace Tests;

use ByJG\JinjaPhp\Template;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * An operator, a tilde or a pipe inside a quoted string is part of the string, not of the expression.
 */
class TemplateQuotedOperatorsTest extends TestCase
{
    public static function templateProvider(): array
    {
        return [
            'tilde in literal' => ['{{ "a ~ b" }}', 'a ~ b'],
            'pipe in literal' => ['{{ "a | b" }}', 'a | b'],
            'tilde in single-quoted literal' => ["{{ 'a ~ b' }}", 'a ~ b'],
            'concatenation with tilde in literal' => ['{{ name ~ "a ~ b" }}', 'qa ~ b'],
            'concatenation with pipe in literal' => ['{{ name ~ " | " ~ name }}', 'q | q'],
            'filter on literal with pipe' => ['{{ "a | b" | upper }}', 'A | B'],
            'filter on literal with tilde' => ['{{ "a ~ b" | upper }}', 'A ~ B'],
            'filter argument with tilde' => ['{{ tilde | replace(" ~ ", "-") }}', 'a-b'],
            'comparison with tilde in literal' => ['{{ tilde == "a ~ b" }}', 'true'],
            'comparison with pipe in literal' => ['{{ pipe == "a | b" }}', 'true'],
            'in with tilde in literal' => ['{{ "b" in "a ~ b" }}', 'true'],
            'variable in literal with tilde' => ['{{ tilde in "a ~ b" }}', 'true'],
            'literal with tilde in list' => ['{{ "a ~ b" in list }}', 'true'],
            'operator in literal' => ['{{ "a == b" }}', 'a == b'],
            'concatenation with operator in literal' => ['{{ name ~ "1 + 1" }}', 'q1 + 1'],
            'key with minus, double quotes' => ['{{ items["a-b"] }}', 'K'],
            'key with minus, single quotes' => ["{{ items['a-b'] ~ name }}", 'Kq'],
            'if with tilde in literal' => ['{% if tilde == "a ~ b" %}yes{% else %}no{% endif %}', 'yes'],
        ];
    }

    #[DataProvider('templateProvider')]
    public function testOperatorInsideQuotesIsText(string $template, string $expected): void
    {
        $variables = [
            'name' => 'q',
            'tilde' => 'a ~ b',
            'pipe' => 'a | b',
            'items' => ['a-b' => 'K'],
            'list' => ['a ~ b', 'z'],
        ];

        $this->assertSame($expected, (new Template($template))->render($variables));
    }
}
