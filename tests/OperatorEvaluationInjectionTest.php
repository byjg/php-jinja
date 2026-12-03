<?php

namespace Tests;

use ByJG\JinjaPhp\Template;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * GHSA-j7mh-cr42-ggwj: context strings used as operands must be treated as data, never as PHP code.
 */
class OperatorEvaluationInjectionTest extends TestCase
{
    private string $marker;

    #[\Override]
    protected function setUp(): void
    {
        $this->marker = sys_get_temp_dir() . '/byjg-operator-' . bin2hex(random_bytes(8));
    }

    #[\Override]
    protected function tearDown(): void
    {
        if (is_file($this->marker)) {
            unlink($this->marker);
        }
    }

    public static function payloadProvider(): array
    {
        return [
            'starts with quote' => ["'m' . file_put_contents(%s, 'written')"],
            'starts and ends with quote' => ["'m' . file_put_contents(%s, 'written') . 'z'"],
            'quote in the middle' => ["x' . file_put_contents(%s, 'written') . '"],
            'escaped quote' => ["a\\' . file_put_contents(%s, 'written') . '"],
        ];
    }

    private function payload(string $format): string
    {
        // Pass it through JSON, as user data usually arrives
        $payload = sprintf($format, var_export($this->marker, true));
        return json_decode(json_encode($payload, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    }

    #[DataProvider('payloadProvider')]
    public function testArithmeticDoesNotExecuteContextString(string $format): void
    {
        $error = null;
        try {
            (new Template('{{ payload + 0 }}'))->render(['payload' => $this->payload($format)]);
        } catch (\Throwable $caught) {
            $error = $caught;
        }

        $this->assertFileDoesNotExist($this->marker);
        $this->assertInstanceOf(\TypeError::class, $error);
    }

    #[DataProvider('payloadProvider')]
    public function testComparisonDoesNotExecuteContextString(string $format): void
    {
        $output = (new Template('{{ payload == "a" }}'))->render(['payload' => $this->payload($format)]);

        $this->assertFileDoesNotExist($this->marker);
        $this->assertSame('false', $output);
    }

    #[DataProvider('payloadProvider')]
    public function testIfConditionDoesNotExecuteContextString(string $format): void
    {
        $output = (new Template('{% if payload == "a" %}yes{% else %}no{% endif %}'))
            ->render(['payload' => $this->payload($format)]);

        $this->assertFileDoesNotExist($this->marker);
        $this->assertSame('no', $output);
    }

    #[DataProvider('payloadProvider')]
    public function testInOperatorDoesNotExecuteContextString(string $format): void
    {
        $payload = $this->payload($format);

        $this->assertSame('true', (new Template('{{ "file_put_contents" in payload }}'))->render(['payload' => $payload]));
        $this->assertSame('false', (new Template('{{ payload in "abc" }}'))->render(['payload' => $payload]));
        $this->assertSame('false', (new Template('{{ payload in items }}'))->render(['payload' => $payload, 'items' => ['a']]));
        $this->assertSame('true', (new Template('{{ payload in items }}'))->render(['payload' => $payload, 'items' => [$payload]]));
        $this->assertFileDoesNotExist($this->marker);
    }

    public function testInOperatorDoesNotReparseContextStringAsExpression(): void
    {
        $this->assertSame('true', (new Template('{{ "b" in payload }}'))->render(['payload' => 'a ~ b']));
        $this->assertSame('true', (new Template('{{ "x" in payload }}'))->render(['payload' => 'x | upper']));
        $this->assertSame(
            'false',
            (new Template('{{ "SECRET" in payload }}'))->render(['payload' => "z' ~ secret ~ '", 'secret' => 'SECRET'])
        );
    }
}
