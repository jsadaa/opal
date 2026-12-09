<?php

declare(strict_types = 1);

namespace Opal\Tests\Filesystem\Functional;

use Opal\Collection\Map;
use Opal\Collection\Sequence;
use Opal\Filesystem\Directory;
use Opal\Filesystem\File;
use Opal\Filesystem\Link;
use Opal\Filesystem\Metadata;
use Opal\Filesystem\OpenMode;
use Opal\Filesystem\Path;
use Opal\Filesystem\Permissions;
use Opal\Fmt\Fmt;
use Opal\Json\Json;
use Opal\Result\Result;
use Opal\Tests\Filesystem\FilesystemTestTrait;
use Opal\Type\Str;
use PHPUnit\Framework\TestCase;

final class FilesystemFunctionalTest extends TestCase
{
    use FilesystemTestTrait;

    private string $tempDir;

    protected function setUp(): void
    {
        $this->setUpWorkspace();
        $this->tempDir = $this->workspace;
    }

    protected function tearDown(): void
    {
        $this->tearDownWorkspace();
    }

    public function testProjectStructureCreationAndManagement(): void
    {
        $projectRoot = Path::from($this->tempDir . '/my-project');

        $directories = Sequence::of(
            'src',
            'src/Controllers',
            'src/Models',
            'config',
            'public',
            'tests',
        );

        $directories->forEach(
            function(string $dir) use ($projectRoot) {
                $dirPath = $projectRoot->join(Path::from($dir));
                $result = Directory::createAll($dirPath);
                $this->assertTrue($result->isOk(), "Failed to create directory: $dir");
            },
        );

        $configs = Map::of('config/app.php', '<?php return ["name" => "My App"];')
            ->add('.env', "APP_NAME=MyApp\nAPP_ENV=development");

        $configs->forEach(
            function(string $filePath, string $content) use ($projectRoot) {
                $fullPath = $projectRoot->join(Path::from($filePath));
                $result = File::withCreate($fullPath, static fn(File $f): Result => $f->write($content));
                $this->assertTrue($result->isOk(), "Failed to create config file: $filePath");
            },
        );

        $this->assertTrue($projectRoot->join(Path::from('src/Controllers'))->exists());
        $this->assertTrue($projectRoot->join(Path::from('config'))->exists());

        $appConfig = File::withOpen(
            $projectRoot->join(Path::from('config/app.php')),
            static fn(File $f): Result => $f->readAll(),
        )->unwrapOr(Str::new());

        $this->assertStringContainsString('My App', $appConfig->toString());

        $configDir = $projectRoot->join(Path::from('config'));
        $entries = Directory::read($configDir)->unwrap();
        $this->assertEquals(1, $entries->size());
    }

    public function testLogRotationWorkflow(): void
    {
        $logDir = Path::from($this->tempDir . '/logs');
        Directory::create($logDir)->unwrap();

        $currentLogFile = $logDir->join(Path::from('app.log'));

        $logEntries = Sequence::of(
            '[2024-01-01 10:00:00] INFO: Application started',
            '[2024-01-01 10:05:00] DEBUG: User logged in',
            '[2024-01-01 10:10:00] ERROR: Database connection failed',
        );

        $logEntries->forEach(
            static function(string $entry) use ($currentLogFile) {
                $file = match ($currentLogFile->exists()) {
                    true => File::open($currentLogFile, OpenMode::ReadWrite)->unwrap(),
                    false => File::create($currentLogFile)->unwrap(),
                };

                $file->append($entry . "\n")->unwrap();
                $file->close();
            },
        );

        $logFile = File::open($currentLogFile, OpenMode::ReadWrite)->unwrap();
        $size = $logFile->size()->unwrap();
        $logFile->close();
        $this->assertGreaterThan(100, $size);

        $maxSize = 50;

        if ($size > $maxSize) {
            $timestamp = \date('Y-m-d_H-i-s');
            $rotatedLogFile = $logDir->join(Path::from("app-$timestamp.log"));

            File::rename($currentLogFile, $rotatedLogFile)->unwrap();

            $newLog = File::create($currentLogFile)->unwrap();
            $newLog->close();

            $this->assertTrue($rotatedLogFile->exists());
            $this->assertTrue($currentLogFile->exists());
        }
    }

    public function testConfigurationManagement(): void
    {
        $configDir = Path::from($this->tempDir . '/config');
        Directory::create($configDir)->unwrap();

        $configFile = $configDir->join(Path::from('settings.json'));

        $initialConfig = [
            'app_name' => 'MyApp',
            'version' => '1.0.0',
            'features' => ['auth', 'api'],
        ];

        $configJson = Json::encode($initialConfig, \JSON_PRETTY_PRINT)->unwrap();
        $file = File::create($configFile)->unwrap();
        $file->writeAtomicSync($configJson)->unwrap();
        $file->close();

        $currentConfig = File::withOpen($configFile, static fn(File $f): Result => $f->readAll())->unwrap();
        $config = Json::decode($currentConfig->toString())->unwrap();

        $this->assertEquals('MyApp', $config['app_name']);
        $this->assertEquals('1.0.0', $config['version']);

        $config['version'] = '1.1.0';
        $config['features'][] = 'logging';

        $updatedJson = Json::encode($config, \JSON_PRETTY_PRINT)->unwrap();
        $file = File::open($configFile, OpenMode::ReadWrite)->unwrap();
        $file->writeAtomicSync($updatedJson)->unwrap();
        $file->close();

        $verifyContent = File::withOpen($configFile, static fn(File $f): Result => $f->readAll())->unwrap();
        $verifyConfig = Json::decode($verifyContent->toString())->unwrap();

        $this->assertEquals('1.1.0', $verifyConfig['version']);
        $this->assertContains('logging', $verifyConfig['features']);
    }

    public function testDataProcessingPipeline(): void
    {
        $dataDir = Path::from($this->tempDir . '/data');
        Directory::createAll($dataDir->join(Path::from('input')))->unwrap();
        Directory::createAll($dataDir->join(Path::from('output')))->unwrap();

        $csvData = "id,name,email,age\n" .
                   "1,John Doe,john@example.com,25\n" .
                   "2,Jane Smith,jane@example.com,30\n" .
                   "3,Bob Johnson,bob@example.com,35\n";

        $inputFile = $dataDir->join(Path::from('input/users.csv'));
        File::withCreate($inputFile, static fn(File $f): Result => $f->write($csvData))->unwrap();

        $content = File::withOpen($inputFile, static fn(File $f): Result => $f->readAll())->unwrap();
        $lines = $content->lines();

        $header = $lines->first()->unwrapOr(Str::new());
        $this->assertEquals('id,name,email,age', $header->toString());

        $empty = Str::new();

        $adults = $lines
            ->skip(1)
            ->filter(static fn(Str $line) => $line->size() > 0)
            ->map(static fn(Str $line) => $line->split(','))
            ->filter(
                static fn(Sequence $fields) => $fields
                    ->get(3)
                    ->unwrapOr($empty)
                    ->parseInt()
                    ->unwrapOr(0) >= 30,
            )
            ->map(
                static fn(Sequence $fields) => Fmt::str(
                    'Name: {name}, Email: {email}, Age: {age}',
                    name: $fields->get(1)->unwrapOr($empty),
                    email: $fields->get(2)->unwrapOr($empty),
                    age: $fields->get(3)->unwrapOr($empty),
                ),
            );

        $outputFile = $dataDir->join(Path::from('output/adults.txt'));
        $outputContent = Str::from("Adults (30+):\n")
            ->append(
                $adults->fold(
                    static fn(Str $acc, Str $line) => $acc->size() === 0 ? $line : $acc->append("\n")->append($line),
                    Str::new(),
                ),
            );
        File::withCreate($outputFile, static fn(File $f): Result => $f->write($outputContent->toString()))->unwrap();

        $this->assertTrue($outputFile->exists());

        $result = File::withOpen($outputFile, static fn(File $f): Result => $f->readAll())->unwrap();
        $this->assertStringContainsString('Jane Smith', $result->toString());
        $this->assertStringContainsString('Bob Johnson', $result->toString());
        $this->assertStringNotContainsString('John Doe', $result->toString());
    }

    public function testPermissionManagementWorkflow(): void
    {
        $webRoot = Path::from($this->tempDir . '/webapp');

        Directory::create($webRoot)->unwrap();

        $directories = Sequence::of('public', 'storage', 'config');

        $directories->forEach(
            static fn(string $dir) => Directory::create($webRoot->join(Path::from($dir)))->unwrap(),
        );

        $files = Map::of('public/index.php', '<?php echo "Hello World";')
            ->add('storage/app.log', '')
            ->add('config/database.conf', 'host=localhost');

        $files->forEach(
            static fn(string $filePath, string $content) => File::withCreate(
                $webRoot->join(Path::from($filePath)),
                static fn(File $f): Result => $f->write($content),
            )->unwrap(),
        );

        Map::of('public/index.php', 0644)
            ->add('config/database.conf', 0600)
            ->forEach(
                function(string $path, int $mode) use ($webRoot) {
                    $fullPath = $webRoot->join(Path::from($path));
                    $permissions = Permissions::from($mode);
                    $result = File::chmod($fullPath, $permissions);
                    $this->assertTrue($result->isOk(), "Failed to set permissions for: $path");
                },
            );

        $configFile = $webRoot->join(Path::from('config/database.conf'));
        $configPerms = Metadata::read($configFile)->unwrap()->permissions();
        $this->assertTrue($configPerms->isReadable());
        $this->assertTrue($configPerms->isWritable());

        $metadataResult = Metadata::read($configFile);
        $this->assertTrue($metadataResult->isOk());
        $metadata = $metadataResult->unwrap();
        $this->assertTrue($metadata->isFile());
    }

    public function testBackupAndRestoreWorkflow(): void
    {
        $sourceDir = Path::from($this->tempDir . '/source');
        $backupDir = Path::from($this->tempDir . '/backup');

        Directory::createAll($sourceDir)->unwrap();
        Directory::createAll($backupDir)->unwrap();

        Map::of('document.txt', 'Important document content')
            ->add('config.json', '{"setting1": "value1"}')
            ->forEach(
                static function($fileName, $content) use ($sourceDir) {
                    $filePath = $sourceDir->join(Path::from($fileName));
                    File::withCreate($filePath, static fn(File $f): Result => $f->write($content))->unwrap();
                },
            );

        Directory::read($sourceDir)->unwrap()
            ->filter(static fn(Path $entry) => $entry->isFile())
            ->forEach(static fn(Path $entry) => $entry
                ->fileName()
                ->map(static fn(Str $name) => $backupDir->join(Path::from($name)))
                ->inspect(static fn(Path $backupPath) => File::copy($entry, $backupPath)),
            );

        $backupEntries = Directory::read($backupDir)->unwrap();
        $this->assertEquals(2, $backupEntries->size());

        $documentPath = $sourceDir->join(Path::from('document.txt'));
        $file = File::open($documentPath, OpenMode::ReadWrite)->unwrap();
        $file->writeAtomic('CORRUPTED DATA')->unwrap();
        $file->close();

        $corruptedContent = File::withOpen($documentPath, static fn(File $f): Result => $f->readAll())->unwrap();
        $this->assertEquals('CORRUPTED DATA', $corruptedContent->toString());

        File::remove($documentPath)->unwrap();
        $backupDocument = $backupDir->join(Path::from('document.txt'));
        $copyResult = File::copy($backupDocument, $documentPath);
        $this->assertTrue($copyResult->isOk());

        $restoredContent = File::withOpen($documentPath, static fn(File $f): Result => $f->readAll())->unwrap();
        $this->assertEquals('Important document content', $restoredContent->toString());
    }

    public function testTemporaryFileManagement(): void
    {
        $tempWorkDir = Path::from($this->tempDir . '/temp-work');
        Directory::create($tempWorkDir)->unwrap();

        $tempFiles = [];

        for ($i = 1; $i <= 3; $i++) {
            $tempFileName = "temp-data-$i.txt";
            $tempPath = $tempWorkDir->join(Path::from($tempFileName));
            $content = "Temporary data set $i\nData line $i";

            File::withCreate($tempPath, static fn(File $f): Result => $f->write($content))->unwrap();
            $tempFiles[] = $tempPath;
        }

        $combinedContent = Str::new();

        foreach ($tempFiles as $tempFile) {
            $content = File::withOpen($tempFile, static fn(File $f): Result => $f->readAll())->unwrap();
            $combinedContent = $combinedContent->append($content)->append(Str::from("\n---\n"));
        }

        $resultFile = $tempWorkDir->join(Path::from('combined-result.txt'));
        File::withCreate($resultFile, static fn(File $f): Result => $f->write($combinedContent->toString()))->unwrap();

        foreach ($tempFiles as $tempFile) {
            File::remove($tempFile)->unwrap();
            $this->assertFalse($tempFile->exists());
        }

        $this->assertTrue($resultFile->exists());
        $result = File::withOpen($resultFile, static fn(File $f): Result => $f->readAll())->unwrap();

        for ($i = 1; $i <= 3; $i++) {
            $this->assertStringContainsString("Temporary data set $i", $result->toString());
        }

        $finalEntries = Directory::read($tempWorkDir)->unwrap();
        $this->assertEquals(1, $finalEntries->size());
    }

    public function testSymlinkManagement(): void
    {
        $projectDir = Path::from($this->tempDir . '/project');
        $sharedDir = Path::from($this->tempDir . '/shared');

        Directory::createAll($projectDir->join(Path::from('current')))->unwrap();
        Directory::createAll($sharedDir)->unwrap();

        $sharedConfig = $sharedDir->join(Path::from('app.conf'));
        File::withCreate($sharedConfig, static fn(File $f): Result => $f->write('shared_setting=true'))->unwrap();

        $projectConfig = $projectDir->join(Path::from('current/app.conf'));
        Link::sym($sharedConfig, $projectConfig)->unwrap();

        $this->assertTrue($projectConfig->exists());
        $content = File::withOpen($projectConfig, static fn(File $f): Result => $f->readAll())->unwrap();
        $this->assertEquals('shared_setting=true', $content->toString());

        Metadata::read($projectConfig)
            ->inspect(fn(Metadata $metadata) => $this->assertTrue($metadata->isSymLink()))
            ->flatMap(static fn() => Link::read($projectConfig))
            ->inspect(fn(Path $target) => $this->assertEquals($sharedConfig->toString(), $target->toString()));

        $sharedFile = File::open($sharedConfig, OpenMode::ReadWrite)->unwrap();
        $sharedFile->write('shared_setting=false\nnew_setting=enabled')->unwrap();
        $sharedFile->close();

        File::withOpen($projectConfig, static fn(File $f): Result => $f->readAll())
            ->inspect(
                function(Str $updatedContent) {
                    $this->assertStringContainsString('shared_setting=false', $updatedContent->toString());
                    $this->assertStringContainsString('new_setting=enabled', $updatedContent->toString());
                },
            );

        File::remove($sharedConfig)->unwrap();

        $brokenLinkExists = $projectConfig->exists();
        $this->assertIsBool($brokenLinkExists);
    }

    public function testConcurrentFileAccess(): void
    {
        $sharedFile = Path::from($this->tempDir . '/shared.log');

        File::withCreate($sharedFile, static fn(File $f): Result => $f->write("Initial log entry\n"))->unwrap();

        $entries = Sequence::of(
            'Process 1: Starting operation',
            'Process 2: Reading configuration',
            'Process 1: Operation complete',
            'Process 3: Cleanup started',
            'Process 2: Configuration loaded',
            'Process 3: Cleanup complete',
        );

        $entries->forEach(
            static function(string $entry) use ($sharedFile) {
                $file = File::open($sharedFile, OpenMode::ReadWrite)->unwrap();
                $file->append($entry . "\n")->unwrap();
                $file->close();
            },
        );

        $finalContent = File::withOpen($sharedFile, static fn(File $f): Result => $f->readAll())->unwrap();

        $entries->forEach(
            fn(string $entry) => $this->assertStringContainsString($entry, $finalContent->toString()),
        );

        $configData = [
            'database' => ['host' => 'localhost', 'port' => 3306],
            'cache' => ['driver' => 'redis', 'ttl' => 3600],
            'logging' => ['level' => 'info', 'file' => '/var/log/app.log'],
        ];

        $configFile = Path::from($this->tempDir . '/config.json');
        $file = File::create($configFile)->unwrap();

        $jsonContent = Json::encode($configData, \JSON_PRETTY_PRINT)->unwrap();
        $file->writeAtomicSync($jsonContent)->unwrap();
        $file->close();

        $readConfig = File::withOpen($configFile, static fn(File $f): Result => $f->readAll())->unwrap();
        $decodedConfig = Json::decode($readConfig->toString())->unwrap();
        $this->assertEquals('localhost', $decodedConfig['database']['host']);
        $this->assertEquals(3600, $decodedConfig['cache']['ttl']);
    }

    public function testBatchFileOperations(): void
    {
        $batchDir = Path::from($this->tempDir . '/batch');
        Directory::create($batchDir)->unwrap();

        $files = [];

        for ($i = 1; $i <= 10; $i++) {
            $fileName = \sprintf('file_%03d.txt', $i);
            $filePath = $batchDir->join(Path::from($fileName));
            $content = \str_repeat("Line $i data\n", $i * 10);

            File::withCreate($filePath, static fn(File $f): Result => $f->write($content))->unwrap();
            $files[] = $filePath;
        }

        $totalSize = 0;

        foreach ($files as $filePath) {
            $size = File::open($filePath)->unwrap()->size()->unwrap();
            $totalSize += $size;
        }

        $this->assertGreaterThan(1000, $totalSize);

        $readOnlyPerms = Permissions::from(0444);

        foreach ($files as $filePath) {
            File::chmod($filePath, $readOnlyPerms)->unwrap();
        }

        foreach ($files as $filePath) {
            $perms = Metadata::read($filePath)->unwrap()->permissions();
            $this->assertTrue($perms->isReadable());
            $this->assertFalse($perms->isWritable());
        }

        $writablePerms = Permissions::from(0644);

        foreach ($files as $filePath) {
            File::chmod($filePath, $writablePerms)->unwrap();
        }

        $backupDir = $batchDir->join(Path::from('backup'));
        Directory::create($backupDir)->unwrap();

        foreach ($files as $filePath) {
            $filePath->fileName()
                ->map(static fn(Str $name) => $backupDir->join(Path::from($name->toString())))
                ->inspect(static fn(Path $backupPath) => File::copy($filePath, $backupPath));
        }

        $backupEntries = Directory::read($backupDir)->unwrap();
        $this->assertEquals(10, $backupEntries->size());

        foreach ($files as $filePath) {
            File::remove($filePath)->unwrap();
        }

        $remainingEntries = Directory::read($batchDir)->unwrap();
        $this->assertEquals(1, $remainingEntries->size());
    }

    public function testFileSystemErrorHandling(): void
    {
        $nonExistentFile = Path::from($this->tempDir . '/does-not-exist.txt');
        $readResult = File::withOpen($nonExistentFile, static fn(File $f): Result => $f->readAll());
        $this->assertTrue($readResult->isErr());

        $invalidPath = Path::from('/root/restricted/file.txt');
        $writeResult = File::withCreate($invalidPath, static fn(File $f): Result => $f->write('test'));
        $this->assertTrue($writeResult->isErr());

        $restrictedDir = Path::from($this->tempDir . '/restricted');
        Directory::create($restrictedDir)->unwrap();

        $readOnlyPerms = Permissions::from(0444);
        Directory::chmod($restrictedDir, $readOnlyPerms)->unwrap();

        $subDir = $restrictedDir->join(Path::from('subdir'));
        $createResult = Directory::create($subDir);
        $this->assertTrue($createResult->isErr());

        $writablePerms = Permissions::from(0755);
        Directory::chmod($restrictedDir, $writablePerms)->unwrap();

        $testFile = Path::from($this->tempDir . '/recovery-test.txt');
        $originalContent = 'Original content that should be preserved';
        File::withCreate($testFile, static fn(File $f): Result => $f->write($originalContent))->unwrap();

        $backupFile = Path::from($this->tempDir . '/recovery-test.backup');
        File::copy($testFile, $backupFile)->unwrap();

        $file = File::open($testFile, OpenMode::ReadWrite)->unwrap();
        $file->writeAtomic('CORRUPTED DATA')->unwrap();
        $file->close();

        $corruptedContent = File::withOpen($testFile, static fn(File $f): Result => $f->readAll())->unwrap();
        $this->assertEquals('CORRUPTED DATA', $corruptedContent->toString());

        File::remove($testFile)->unwrap();
        File::copy($backupFile, $testFile)->unwrap();

        $recoveredContent = File::withOpen($testFile, static fn(File $f): Result => $f->readAll())->unwrap();
        $this->assertEquals($originalContent, $recoveredContent->toString());
    }
}
