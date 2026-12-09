<?php

namespace Tests;

use ByJG\JinjaPhp\Template;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * GHSA-j7mh-cr42-ggwj: an array from the context used with an operator is data, never PHP code.
 * Its strings used to reach eval() inside a double-quoted JSON string, where PHP runs {${...}}.
 */
class ArrayOperandInjectionTest extends TestCase
{
    /**
     * A constant the payloads define when PHP runs them. A name with no character that
     * json_encode() escapes, so the payload survives the way it reached eval() before.
     */
    private string $marker;

    #[\Override]
    protected function setUp(): void
    {
        $this->marker = 'BYJG_ARRAY_OPERAND_' . bin2hex(random_bytes(8));
    }

    /**
     * Strings that PHP would run if they were placed inside a double-quoted string
     */
    private function payloads(): array
    {
        return [
            "{\${define('{$this->marker}', 1)}}",
            "{\$x[define('{$this->marker}', 1)]}",
        ];
    }

    private function assertNotExecuted(string $message = ''): void
    {
        $this->assertFalse(defined($this->marker), $message);
    }

    public static function templateProvider(): array
    {
        return [
            'equal' => ['{{ a == b }}'],
            'not equal' => ['{{ a != b }}'],
            'merge then compare' => ['{{ a + b == b }}'],
            'if' => ['{% if a == b %}yes{% endif %}'],
            'and' => ['{{ a and b }}'],
            'in' => ['{{ b in a }}'],
        ];
    }

    #[DataProvider('templateProvider')]
    public function testArrayOperandIsNotExecuted(string $template): void
    {
        foreach ([$this->payloads(), [[$this->payloads()]], ['key' => $this->payloads()[0]]] as $array) {
            try {
                (new Template($template))->render(['a' => $array, 'b' => ['z']]);
            } catch (\Throwable) {
                // An error is acceptable; running the payload is not
            }
            $this->assertNotExecuted("Payload executed by $template");
        }
    }

    public function testMergedArrayKeepsItsStrings(): void
    {
        // 6.0 prints an array as "Array": compare the merged array instead
        $payload = $this->payloads()[0];
        $result = (new Template('{{ a + b == c }}'))->render(['a' => [$payload], 'b' => ['z'], 'c' => [$payload, 'z']]);

        $this->assertSame('1', $result);
        $this->assertNotExecuted();
    }

    public function testComparesArraysByValue(): void
    {
        $payload = $this->payloads()[0];

        $this->assertSame('1', (new Template('{{ a == b }}'))->render(['a' => [$payload], 'b' => [$payload]]));
        $this->assertSame('', (new Template('{{ a == b }}'))->render(['a' => [$payload], 'b' => ['z']]));
        $this->assertNotExecuted();
    }
}
