<?php

namespace Tests;

use ByJG\JinjaPhp\Exception\TemplateParseException;
use ByJG\JinjaPhp\Template;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A value from the context is data: it is never parsed again as an expression or as template code.
 */
class TemplateInjectionTest extends TestCase
{
    private string $marker;

    #[\Override]
    protected function setUp(): void
    {
        $this->marker = sys_get_temp_dir() . '/byjg-injection-' . bin2hex(random_bytes(8));
    }

    #[\Override]
    protected function tearDown(): void
    {
        if (is_file($this->marker)) {
            unlink($this->marker);
        }
    }

    private function payload(string $format): string
    {
        return sprintf($format, var_export($this->marker, true));
    }

    public static function parenthesesProvider(): array
    {
        $payload = "'x' . file_put_contents(%s, 'w') . 'y'";
        return [
            'parenthesized variable' => ['{{ (p) }}', $payload, $payload],
            'comparison' => ['{{ (p) == "a" }}', $payload, 'false'],
            'concatenation' => ['{{ "a" ~ (p) ~ "b" }}', $payload, "a{$payload}b"],
            'if condition' => ['{% if (p) == "a" %}yes{% else %}no{% endif %}', $payload, 'no'],
            'nested parentheses' => ['{{ ((p)) }}', $payload, $payload],
        ];
    }

    #[DataProvider('parenthesesProvider')]
    public function testParenthesesDoNotExecuteContextString(string $template, string $format, string $expected): void
    {
        $output = (new Template($template))->render(['p' => $this->payload($format)]);

        $this->assertFileDoesNotExist($this->marker);
        $this->assertSame($this->payload($expected), $output);
    }

    public static function loopProvider(): array
    {
        return [
            'loop item' => ['{% for c in items %}{{ c }}{% endfor %}'],
            'loop item in if' => ['{% for c in items %}{% if loop.first %}{{ c }}{% endif %}{% endfor %}'],
            'nested loop' => ['{% for i in [1] %}{% for c in items %}{{ c }}{% endfor %}{% endfor %}'],
            'loop item field' => ['{% for c in comments %}{{ c.text }}{% endfor %}'],
            'outside a loop' => ['{{ items[0] }}'],
            'in if' => ['{% if 1 == 1 %}{{ items[0] }}{% endif %}'],
        ];
    }

    #[DataProvider('loopProvider')]
    public function testOutputIsNotParsedAsTemplate(string $template): void
    {
        $payloads = [
            $this->payload('{{ "a" . file_put_contents(%s, "w") . "b" }}'),
            '{{ secret }}',
            '{% if 1 == 1 %}IF{% endif %}',
            '{% for x in [1, 2] %}X{% endfor %}',
        ];

        foreach ($payloads as $payload) {
            $output = (new Template($template))->render([
                'items' => [$payload],
                'comments' => [['text' => $payload]],
                'secret' => 'SECRET',
            ]);

            $this->assertSame($payload, $output);
        }
        $this->assertFileDoesNotExist($this->marker);
    }

    public function testOutputPlaceholderCannotBeForged(): void
    {
        $output = (new Template('{{ a }}{{ b }}'))->render(['a' => "\x1A0-1\x1A", 'b' => 'B']);

        $this->assertSame("\x1A0-1\x1AB", $output);
    }

    public static function literalProvider(): array
    {
        return [
            'double quotes' => ['{{ "a b" }}', 'a b'],
            'single quotes' => ["{{ 'a b' }}", 'a b'],
            'escaped single quote' => ["{{ 'it\\'s' }}", "it's"],
            'escaped double quote' => ['{{ "say \\"hi\\"" }}', 'say "hi"'],
            'newline escape' => ['{{ "a\\nb" }}', "a\nb"],
            'no variable interpolation' => ['{{ "$secret" }}', '$secret'],
            'no PHP expression' => ['{{ "a" . "b" }}', 'ERROR'],
            'integer' => ['{{ 42 }}', '42'],
            'float' => ['{{ 1.5 + 1 }}', '2.5'],
            'boolean' => ['{{ true }}', 'true'],
            'arithmetic with parentheses' => ['{{ (1 + 2) * 3 }}', '9'],
            'nested parentheses' => ['{{ ((a + b) * (a - 1)) }}', '5'],
            'negated group' => ['{{ !(a == b) }}', 'true'],
            'groups on both sides' => ['{{ (a) + (b) }}', '5'],
            'concatenated group' => ['{{ "x" ~ (a + b) }}', 'x5'],
        ];
    }

    #[DataProvider('literalProvider')]
    public function testLiteralIsReadNotExecuted(string $template, string $expected): void
    {
        try {
            $output = (new Template($template))->render(['a' => 2, 'b' => 3, 'secret' => 'SECRET']);
        } catch (TemplateParseException) {
            $output = 'ERROR';
        }

        $this->assertSame($expected, $output);
    }
}
