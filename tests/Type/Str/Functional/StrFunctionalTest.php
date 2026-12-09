<?php

declare(strict_types = 1);

namespace Opal\Tests\Type\Str\Functional;

use Opal\Collection\Pair;
use Opal\Collection\Sequence;
use Opal\Type\Str;
use PHPUnit\Framework\TestCase;

final class StrFunctionalTest extends TestCase
{
    public function testTextProcessingWorkflow(): void
    {
        $text = Str::from("  The Quick Brown Fox  \n  Jumps Over\t\tThe Lazy Dog  ");

        $processed = $text
            ->trim()
            ->toLowercase()
            ->replace(Str::from(' '), Str::from('-'));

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
        $csvData = Str::from("name,age,city\njohn,25,new york\nsarah,32,los angeles\nmike,41,chicago");

        $lines = $csvData->split("\n");
        $this->assertSame(4, $lines->size());

        // Parse header
        $headerFields = $lines->get(0)->unwrap()->split(',');
        $this->assertSame(3, $headerFields->size());

        // Parse data rows: zip header fields with values for each row
        $dataRows = $lines
            ->skip(1)
            ->map(static function(Str $row) use ($headerFields) {
                $fields = $row->split(',');

                return $headerFields->zip($fields)->fold(
                    static fn(array $rowData, Pair $pair) => \array_merge(
                        $rowData,
                        [$pair->first()->toString() => $pair->second()->toString()],
                    ),
                    [],
                );
            });

        $this->assertSame(3, $dataRows->size());
        $firstRow = $dataRows->get(0)->unwrap();
        $this->assertSame('john', $firstRow['name']);
        $this->assertSame('25', $firstRow['age']);
        $this->assertSame('new york', $firstRow['city']);
    }

    public function testMultilingualTextProcessing(): void
    {
        $text = Str::from(
            "English: Hello World\n" .
            "French: Bonjour le monde\n" .
            "German: Hallo Welt\n" .
            "Spanish: Hola Mundo\n" .
            "Chinese: 你好世界\n" .
            "Arabic: مرحبا بالعالم\n" .
            "Russian: Привет мир\n" .
            "Japanese: こんにちは世界\n",
        );

        $matches = $text->matches('/Hola|Hello|Bonjour|Hallo|你好|مرحبا|Привет|こんにちは/u')->unwrap();

        $this->assertSame(8, $matches->size());

        $replaced = $text->replace(Str::from('English: '), Str::from('Greeting: '))
            ->replace(Str::from('French: '), Str::from('Greeting: '))
            ->replace(Str::from('German: '), Str::from('Greeting: '))
            ->replace(Str::from('Spanish: '), Str::from('Greeting: '))
            ->replace(Str::from('Chinese: '), Str::from('Greeting: '))
            ->replace(Str::from('Arabic: '), Str::from('Greeting: '))
            ->replace(Str::from('Russian: '), Str::from('Greeting: '))
            ->replace(Str::from('Japanese: '), Str::from('Greeting: '));

        $greetingMatches = $replaced->matches('/Greeting:/u')->unwrap();
        $this->assertSame(8, $greetingMatches->size());
    }

    public function testUrlBuilding(): void
    {
        $scheme = Str::from('https');
        $domain = Str::from('example.com');
        $path = Str::from('/api/v1/users');

        $queryParams = Sequence::of(
            Str::from('id=12345'),
            Str::from('format=json'),
            Str::from('fields=name,email,address'),
        );

        // Build query string using fold — no mutable flag needed
        $queryString = $queryParams->fold(
            static fn(Str $acc, Str $param) => $acc->size() === 0
                ? Str::from('?')->append($param)
                : $acc->append(Str::from('&'))->append($param),
            Str::new(),
        );

        $url = $scheme
            ->append(Str::from('://'))
            ->append($domain)
            ->append($path)
            ->append($queryString);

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
        $jsonText = Str::from('{"users":[{"name":"John","email":"john@example.com"},'
            . '{"name":"Alice","email":"alice@example.com"},'
            . '{"name":"Bob","email":"bob@example.com"}]}');

        // Extract email addresses using regex
        $emailMatches = $jsonText->matches('/(\w+@\w+\.\w+)/u')->unwrap();
        $this->assertSame(3, $emailMatches->size());

        // Extract patterns with their positions
        $nameIndices = $jsonText->matchIndices('/"name":"(\w+)"/u')->unwrap();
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
        $template = Str::from("Dear {{name}},\n\nThank you for your purchase of {{product}} on {{date}}."
            . "\n\nYour order number is {{order_id}}.\n\nRegards,\nThe {{company}} Team");

        $processed = $template
            ->replace(Str::from('{{name}}'), Str::from('John Smith'))
            ->replace(Str::from('{{product}}'), Str::from('Premium Widget'))
            ->replace(Str::from('{{date}}'), Str::from('2023-04-15'))
            ->replace(Str::from('{{order_id}}'), Str::from('ORD-12345'))
            ->replace(Str::from('{{company}}'), Str::from('Acme Corp'));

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
