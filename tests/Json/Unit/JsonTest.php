<?php

declare(strict_types = 1);

namespace Opal\Tests\Json\Unit;

use Opal\Json\Exception\JsonDecodingError;
use Opal\Json\Exception\JsonEncodingError;
use Opal\Json\Exception\JsonValidationError;
use Opal\Json\Json;
use Opal\Type\Str;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the Json module.
 */
final class JsonTest extends TestCase
{
    public function testEncode(): void
    {
        $data = ['foo' => 'bar', 'baz' => 123];
        $result = Json::encode($data);

        $this->assertTrue($result->isOk());
        $this->assertJsonStringEqualsJsonString('{"foo":"bar","baz":123}', $result->unwrap());
    }

    public function testEncodeStr(): void
    {
        $result = Json::encodeToStr(['test' => true]);

        $this->assertTrue($result->isOk());
        $this->assertInstanceOf(Str::class, $result->unwrap());
        $this->assertEquals('{"test":true}', $result->unwrap()->toString());
    }

    public function testEncodeError(): void
    {
        // Resources cannot be JSON encoded
        $resource = \fopen('php://memory', 'r');
        $result = Json::encode(['res' => $resource]);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(JsonEncodingError::class, $result->unwrapErr());
        \fclose($resource);
    }

    public function testDecode(): void
    {
        $json = '{"foo":"bar","baz":123}';
        $result = Json::decode($json);

        $this->assertTrue($result->isOk());
        $this->assertEquals(['foo' => 'bar', 'baz' => 123], $result->unwrap());
    }

    public function testDecodeStr(): void
    {
        $json = Str::from('{"foo":"bar"}');
        $result = Json::decode($json);

        $this->assertTrue($result->isOk());
        $this->assertEquals(['foo' => 'bar'], $result->unwrap());
    }

    public function testDecodeError(): void
    {
        $json = '{invalid json}';
        $result = Json::decode($json);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(JsonDecodingError::class, $result->unwrapErr());
    }

    public function testValidate(): void
    {
        $this->assertTrue(Json::validate('{"foo":"bar"}')->isOk());
        $this->assertTrue(Json::validate('{invalid}')->isErr());
        $this->assertInstanceOf(JsonValidationError::class, Json::validate('{invalid}')->unwrapErr());
    }
}
