<?php

declare(strict_types = 1);

namespace Opal\Tests\Type\Str\Functional;

use Opal\Collection\Sequence;
use Opal\Type\Str;
use PHPUnit\Framework\TestCase;

final class StrFunctionalTest extends TestCase
{
    public function testTextProcessingWorkflow(): void
    {
        $text = Str::of("  The Quick Brown Fox  \n  Jumps Over\t\tThe Lazy Dog  ");

        $processed = $text
            ->trim()
            ->toLowercase()
            ->replace(Str::of(' '), Str::of('-'));

        $this->assertStringContainsString('the-quick-brown-fox', $processed->toString());
        $this->assertStringContainsString('jumps-over', $processed->toString());
        $this->assertStringContainsString('the-lazy-dog', $processed->toString());

        $this->assertStringStartsNotWith(' ', $processed->toString());
        $this->assertStringEndsNotWith(' ', $processed->toString());

        $firstPart = $processed->take(15);
        $this->assertSame('the-quick-brown', $firstPart->toString());

        $lastPart = $processed->skip($processed->size() - 8);
        $this->assertSame('lazy-dog', $lastPart->toString());
    }

    public function testCsvParsing(): void
    {
        $csvData = Str::of("name,age,city\njohn,25,new york\nsarah,32,los angeles\nmike,41,chicago");

        $lines = $csvData->split("\n");
        $this->assertSame(4, $lines->size());

        // Parse header
        $header = $lines->get(0)->unwrapOr(null);
        $headerFields = $header->split(',');
        $this->assertSame(3, $headerFields->size());

        // Parse data rows
        $dataRows = Sequence::new();

        for ($i = 1; $i < $lines->size(); $i++) {
            $row = $lines->get($i)->unwrapOr(null);
            $fields = $row->split(',');

            $rowData = [];

            for ($j = 0; $j < $headerFields->size(); $j++) {
                $fieldName = $headerFields->get($j)->unwrapOr(null)->toString();
                $fieldValue = $fields->get($j)->unwrapOr(null)->toString();
                $rowData[$fieldName] = $fieldValue;
            }

            $dataRows = $dataRows->add($rowData);
        }

        $this->assertSame(3, $dataRows->size());
        $firstRow = $dataRows->get(0)->unwrap();
        $this->assertSame('john', $firstRow['name']);
        $this->assertSame('25', $firstRow['age']);
        $this->assertSame('new york', $firstRow['city']);
    }

    public function testMultilingualTextProcessing(): void
    {
        $text = Str::of(
            "English: Hello World\n" .
            "French: Bonjour le monde\n" .
            "German: Hallo Welt\n" .
            "Spanish: Hola Mundo\n" .
            "Chinese: 你好世界\n" .
            "Arabic: مرحبا بالعالم\n" .
            "Russian: Привет мир\n" .
            "Japanese: こんにちは世界\n",
        );

        $matches = $text->matches('/Hola|Hello|Bonjour|Hallo|你好|مرحبا|Привет|こんにちは/u');

        $this->assertSame(8, $matches->size());

        $replaced = $text->replace(Str::of('English: '), Str::of('Greeting: '))
            ->replace(Str::of('French: '), Str::of('Greeting: '))
            ->replace(Str::of('German: '), Str::of('Greeting: '))
            ->replace(Str::of('Spanish: '), Str::of('Greeting: '))
            ->replace(Str::of('Chinese: '), Str::of('Greeting: '))
            ->replace(Str::of('Arabic: '), Str::of('Greeting: '))
            ->replace(Str::of('Russian: '), Str::of('Greeting: '))
            ->replace(Str::of('Japanese: '), Str::of('Greeting: '));

        $greetingMatches = $replaced->matches('/Greeting:/u');
        $this->assertSame(8, $greetingMatches->size());
    }

    public function testUrlBuilding(): void
    {
        $scheme = Str::of('https');
        $domain = Str::of('example.com');
        $path = Str::of('/api/v1/users');

        $queryParams = [
            'id' => '12345',
            'format' => 'json',
            'fields' => 'name,email,address',
        ];

        $queryString = Str::new();
        $first = true;

        foreach ($queryParams as $key => $value) {
            $prefix = $first ? '?' : '&';
            $queryString = $queryString->append(Str::of($prefix . $key . '=' . $value));
            $first = false;
        }

        $url = Str::new()
            ->append(Str::of($scheme->toString() . '://'))
            ->append(Str::of($domain->toString()))
            ->append(Str::of($path->toString()))
            ->append(Str::of($queryString->toString()));

        $expectedUrl = 'https://example.com/api/v1/users?id=12345&format=json&fields=name,email,address';
        $this->assertSame($expectedUrl, $url->toString());

        $this->assertTrue($url->startsWith('https://'));
        $this->assertTrue($url->contains('example.com'));

        $protocol = $url->take(8);
        $this->assertSame('https://', $protocol->toString());

        $domain = $url->skip(8)->take(10);
        $this->assertSame('example.co', $domain->toString());

        $path = $url->skip(19)->take(11);
        $this->assertSame('/api/v1/use', $path->toString());
    }

    public function testTextExtractionAndAnalysis(): void
    {
        $jsonText = Str::of('{"users":[{"name":"John","email":"john@example.com"},'
            . '{"name":"Alice","email":"alice@example.com"},'
            . '{"name":"Bob","email":"bob@example.com"}]}');

        // Extract email addresses using regex
        $emailMatches = $jsonText->matches('/(\w+@\w+\.\w+)/u');
        $this->assertSame(3, $emailMatches->size());

        // Extract patterns with their positions
        $nameIndices = $jsonText->matchIndices('/"name":"(\w+)"/u');
        $this->assertSame(3, $nameIndices->size());

        $this->assertTrue($jsonText->contains('name'));
        $this->assertTrue($jsonText->contains('email'));

        $userPart = $jsonText->skip(2)->take(5);
        $this->assertSame('users', $userPart->toString());

        $namePart = $jsonText->skip(12)->take(4);
        $this->assertSame('name', $namePart->toString());

        $words = $jsonText->removeMatches('/[{}\[\]",:]/u')
            ->unwrap()
            ->toString();

        $this->assertStringContainsString('users', $words);
        $this->assertStringContainsString('name', $words);
        $this->assertStringContainsString('email', $words);
        $this->assertStringContainsString('John', $words);
    }

    public function testTemplateProcessing(): void
    {
        $template = Str::of("Dear {{name}},\n\nThank you for your purchase of {{product}} on {{date}}."
            . "\n\nYour order number is {{order_id}}.\n\nRegards,\nThe {{company}} Team");

        $processed = $template
            ->replace(Str::of('{{name}}'), Str::of('John Smith'))
            ->replace(Str::of('{{product}}'), Str::of('Premium Widget'))
            ->replace(Str::of('{{date}}'), Str::of('2023-04-15'))
            ->replace(Str::of('{{order_id}}'), Str::of('ORD-12345'))
            ->replace(Str::of('{{company}}'), Str::of('Acme Corp'));

        $this->assertFalse($processed->contains('{{'));
        $this->assertFalse($processed->contains('}}'));

        $this->assertTrue($processed->contains('Dear John Smith'));
        $this->assertTrue($processed->contains('Premium Widget'));
        $this->assertTrue($processed->contains('ORD-12345'));

        $firstLine = $processed->split("\n")->get(0)->unwrap();
        $greeting = $firstLine->take(4);
        $name = $firstLine->skip(5);

        $this->assertSame('Dear', $greeting->toString());
        $this->assertSame('John Smith,', $name->toString());
    }
}
