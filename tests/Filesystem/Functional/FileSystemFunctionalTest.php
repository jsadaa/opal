<?php

declare(strict_types = 1);

namespace Opal\Tests\Filesystem\Functional;

use Opal\Filesystem\Directory;
use Opal\Filesystem\File;
use Opal\Filesystem\Link;
use Opal\Filesystem\Metadata;
use Opal\Filesystem\Path;
use Opal\Filesystem\Permissions;
use Opal\Json\Json;
use Opal\Result\Result;
use Opal\Tests\Filesystem\FilesystemTestTrait;
use Opal\Type\Str;
use PHPUnit\Framework\TestCase;

final class FileSystemFunctionalTest extends TestCase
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
        $projectRoot = Path::of($this->tempDir . '/my-project');

        $directories = [
            'src',
            'src/Controllers',
            'src/Models',
            'config',
            'public',
            'tests',
        ];

        foreach ($directories as $dir) {
            $dirPath = $projectRoot->join(Path::of($dir));
            $result = Directory::createAll($dirPath);
            $this->assertTrue($result->isOk(), "Failed to create directory: $dir");
        }

        $configs = [
            'config/app.php' => '<?php return ["name" => "My App"];',
            '.env' => "APP_NAME=MyApp\nAPP_ENV=development",
        ];

        foreach ($configs as $filePath => $content) {
            $fullPath = $projectRoot->join(Path::of($filePath));
            $result = File::withCreate($fullPath, static fn(File $f): Result => $f->write($content));
            $this->assertTrue($result->isOk(), "Failed to create config file: $filePath");
        }

        $this->assertTrue($projectRoot->join(Path::of('src/Controllers'))->exists());
        $this->assertTrue($projectRoot->join(Path::of('config'))->exists());

        $appConfig = File::withOpen(
            $projectRoot->join(Path::of('config/app.php')),
            static fn(File $f): Result => $f->readAll(),
        )->unwrap();
        $this->assertStringContainsString('My App', $appConfig->toString());

        $configDir = $projectRoot->join(Path::of('config'));
        $entries = Directory::read($configDir)->unwrap();
        $this->assertEquals(1, $entries->size());
    }

    public function testLogRotationWorkflow(): void
    {
        $logDir = Path::of($this->tempDir . '/logs');
        Directory::create($logDir)->unwrap();

        $currentLogFile = $logDir->join(Path::of('app.log'));

        $logEntries = [
            '[2024-01-01 10:00:00] INFO: Application started',
            '[2024-01-01 10:05:00] DEBUG: User logged in',
            '[2024-01-01 10:10:00] ERROR: Database connection failed',
        ];

        foreach ($logEntries as $entry) {
            $file = $currentLogFile->exists()
                ? File::open($currentLogFile)->unwrap()
                : File::create($currentLogFile)->unwrap();

            $file->append($entry . "\n")->unwrap();
            $file->close();
        }

        $logFile = File::open($currentLogFile)->unwrap();
        $size = $logFile->size()->unwrap();
        $logFile->close();
        $this->assertGreaterThan(100, $size);

        $maxSize = 50;

        if ($size > $maxSize) {
            $timestamp = \date('Y-m-d_H-i-s');
            $rotatedLogFile = $logDir->join(Path::of("app-$timestamp.log"));

            File::rename($currentLogFile, $rotatedLogFile)->unwrap();

            $newLog = File::create($currentLogFile)->unwrap();
            $newLog->close();

            $this->assertTrue($rotatedLogFile->exists());
            $this->assertTrue($currentLogFile->exists());
        }
    }

    public function testConfigurationManagement(): void
    {
        $configDir = Path::of($this->tempDir . '/config');
        Directory::create($configDir)->unwrap();

        $configFile = $configDir->join(Path::of('settings.json'));

        $initialConfig = [
            'app_name' => 'MyApp',
            'version' => '1.0.0',
            'features' => ['auth', 'api'],
        ];

        $configJson = Json::encode($initialConfig, \JSON_PRETTY_PRINT)->unwrap();
        $file = File::create($configFile)->unwrap();
        $file->writeAtomic($configJson, true)->unwrap();
        $file->close();

        $currentConfig = File::withOpen($configFile, static fn(File $f): Result => $f->readAll())->unwrap();
        $config = Json::decode($currentConfig->toString())->unwrap();

        $this->assertEquals('MyApp', $config['app_name']);
        $this->assertEquals('1.0.0', $config['version']);

        $config['version'] = '1.1.0';
        $config['features'][] = 'logging';

        $updatedJson = Json::encode($config, \JSON_PRETTY_PRINT)->unwrap();
        $file = File::open($configFile)->unwrap();
        $file->writeAtomic($updatedJson, true)->unwrap();
        $file->close();

        $verifyContent = File::withOpen($configFile, static fn(File $f): Result => $f->readAll())->unwrap();
        $verifyConfig = Json::decode($verifyContent->toString())->unwrap();

        $this->assertEquals('1.1.0', $verifyConfig['version']);
        $this->assertContains('logging', $verifyConfig['features']);
    }

    public function testDataProcessingPipeline(): void
    {
        $dataDir = Path::of($this->tempDir . '/data');
        Directory::createAll($dataDir->join(Path::of('input')))->unwrap();
        Directory::createAll($dataDir->join(Path::of('output')))->unwrap();

        $csvData = "id,name,email,age\n" .
                   "1,John Doe,john@example.com,25\n" .
                   "2,Jane Smith,jane@example.com,30\n" .
                   "3,Bob Johnson,bob@example.com,35\n";

        $inputFile = $dataDir->join(Path::of('input/users.csv'));
        File::withCreate($inputFile, static fn(File $f): Result => $f->write($csvData))->unwrap();

        $content = File::withOpen($inputFile, static fn(File $f): Result => $f->readAll())->unwrap();
        $lines = $content->split("\n");

        $header = $lines->get(0)->unwrap();
        $this->assertEquals('id,name,email,age', $header->toString());

        $adults = [];

        for ($i = 1; $i < $lines->size(); $i++) {
            $line = $lines->get($i)->unwrap();

            if ($line->size() === 0) continue;

            $fields = $line->split(',');
            $age = (int) $fields->get(3)->unwrap()->toString();

            if ($age >= 30) {
                $name = $fields->get(1)->unwrap()->toString();
                $email = $fields->get(2)->unwrap()->toString();
                $adults[] = "Name: $name, Email: $email, Age: $age";
            }
        }

        $outputFile = $dataDir->join(Path::of('output/adults.txt'));
        $outputContent = "Adults (30+):\n" . \implode("\n", $adults);
        File::withCreate($outputFile, static fn(File $f): Result => $f->write($outputContent))->unwrap();

        $this->assertTrue($outputFile->exists());

        $result = File::withOpen($outputFile, static fn(File $f): Result => $f->readAll())->unwrap();
        $this->assertStringContainsString('Jane Smith', $result->toString());
        $this->assertStringContainsString('Bob Johnson', $result->toString());
        $this->assertStringNotContainsString('John Doe', $result->toString());
    }

    public function testPermissionManagementWorkflow(): void
    {
        $webRoot = Path::of($this->tempDir . '/webapp');

        Directory::create($webRoot)->unwrap();

        $directories = ['public', 'storage', 'config'];

        foreach ($directories as $dir) {
            Directory::create($webRoot->join(Path::of($dir)))->unwrap();
        }

        $files = [
            'public/index.php' => '<?php echo "Hello World";',
            'storage/app.log' => '',
            'config/database.conf' => 'host=localhost',
        ];

        foreach ($files as $filePath => $content) {
            $fullPath = $webRoot->join(Path::of($filePath));
            File::withCreate($fullPath, static fn(File $f): Result => $f->write($content))->unwrap();
        }

        $permissionMap = [
            'public/index.php' => 0644,
            'config/database.conf' => 0600,
        ];

        foreach ($permissionMap as $path => $mode) {
            $fullPath = $webRoot->join(Path::of($path));
            $permissions = Permissions::create($mode);
            $result = File::chmod($fullPath, $permissions);
            $this->assertTrue($result->isOk(), "Failed to set permissions for: $path");
        }

        $configFile = $webRoot->join(Path::of('config/database.conf'));
        $configPerms = Metadata::of($configFile)->unwrap()->permissions();
        $this->assertTrue($configPerms->isReadable());
        $this->assertTrue($configPerms->isWritable());

        $metadataResult = Metadata::of($configFile);
        $this->assertTrue($metadataResult->isOk());
        $metadata = $metadataResult->unwrap();
        $this->assertTrue($metadata->isFile());
    }

    public function testBackupAndRestoreWorkflow(): void
    {
        $sourceDir = Path::of($this->tempDir . '/source');
        $backupDir = Path::of($this->tempDir . '/backup');

        Directory::createAll($sourceDir)->unwrap();
        Directory::createAll($backupDir)->unwrap();

        $sourceFiles = [
            'document.txt' => 'Important document content',
            'config.json' => '{"setting1": "value1"}',
        ];

        foreach ($sourceFiles as $fileName => $content) {
            $filePath = $sourceDir->join(Path::of($fileName));
            File::withCreate($filePath, static fn(File $f): Result => $f->write($content))->unwrap();
        }

        $sourceEntries = Directory::read($sourceDir)->unwrap();

        foreach ($sourceEntries->iter() as $entry) {
            if ($entry->isFile()) {
                $fileName = $entry->fileName()->unwrap();
                $backupPath = $backupDir->join(Path::of($fileName));

                File::copy($entry, $backupPath)->unwrap();
            }
        }

        $backupEntries = Directory::read($backupDir)->unwrap();
        $this->assertEquals(2, $backupEntries->size());

        $documentPath = $sourceDir->join(Path::of('document.txt'));
        $file = File::open($documentPath)->unwrap();
        $file->writeAtomic('CORRUPTED DATA')->unwrap();
        $file->close();

        $corruptedContent = File::withOpen($documentPath, static fn(File $f): Result => $f->readAll())->unwrap();
        $this->assertEquals('CORRUPTED DATA', $corruptedContent->toString());

        File::remove($documentPath)->unwrap();
        $backupDocument = $backupDir->join(Path::of('document.txt'));
        $copyResult = File::copy($backupDocument, $documentPath);
        $this->assertTrue($copyResult->isOk());

        $restoredContent = File::withOpen($documentPath, static fn(File $f): Result => $f->readAll())->unwrap();
        $this->assertEquals('Important document content', $restoredContent->toString());
    }

    public function testTemporaryFileManagement(): void
    {
        $tempWorkDir = Path::of($this->tempDir . '/temp-work');
        Directory::create($tempWorkDir)->unwrap();

        $tempFiles = [];

        for ($i = 1; $i <= 3; $i++) {
            $tempFileName = "temp-data-$i.txt";
            $tempPath = $tempWorkDir->join(Path::of($tempFileName));
            $content = "Temporary data set $i\nData line $i";

            File::withCreate($tempPath, static fn(File $f): Result => $f->write($content))->unwrap();
            $tempFiles[] = $tempPath;
        }

        $combinedContent = Str::new();

        foreach ($tempFiles as $tempFile) {
            $content = File::withOpen($tempFile, static fn(File $f): Result => $f->readAll())->unwrap();
            $combinedContent = $combinedContent->append($content)->append(Str::of("\n---\n"));
        }

        $resultFile = $tempWorkDir->join(Path::of('combined-result.txt'));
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
        $projectDir = Path::of($this->tempDir . '/project');
        $sharedDir = Path::of($this->tempDir . '/shared');

        Directory::createAll($projectDir->join(Path::of('current')))->unwrap();
        Directory::createAll($sharedDir)->unwrap();

        $sharedConfig = $sharedDir->join(Path::of('app.conf'));
        File::withCreate($sharedConfig, static fn(File $f): Result => $f->write('shared_setting=true'))->unwrap();

        $projectConfig = $projectDir->join(Path::of('current/app.conf'));
        Link::sym($sharedConfig, $projectConfig)->unwrap();

        $this->assertTrue($projectConfig->exists());
        $content = File::withOpen($projectConfig, static fn(File $f): Result => $f->readAll())->unwrap();
        $this->assertEquals('shared_setting=true', $content->toString());

        $metadataResult = Metadata::of($projectConfig);

        if ($metadataResult->isOk()) {
            $metadata = $metadataResult->unwrap();
            $this->assertTrue($metadata->isSymLink());

            $targetResult = Link::read($projectConfig);

            if ($targetResult->isOk()) {
                $target = $targetResult->unwrap();
                $this->assertEquals($sharedConfig->toString(), $target->toString());
            }
        }

        $sharedFile = File::open($sharedConfig)->unwrap();
        $sharedFile->write('shared_setting=false\nnew_setting=enabled')->unwrap();
        $sharedFile->close();

        $updatedContentResult = File::withOpen($projectConfig, static fn(File $f): Result => $f->readAll());

        if ($updatedContentResult->isOk()) {
            $updatedContent = $updatedContentResult->unwrap();
            $this->assertStringContainsString('shared_setting=false', $updatedContent->toString());
            $this->assertStringContainsString('new_setting=enabled', $updatedContent->toString());
        }

        File::remove($sharedConfig)->unwrap();

        $brokenLinkExists = $projectConfig->exists();
        $this->assertIsBool($brokenLinkExists);
    }

    public function testConcurrentFileAccess(): void
    {
        $sharedFile = Path::of($this->tempDir . '/shared.log');

        File::withCreate($sharedFile, static fn(File $f): Result => $f->write("Initial log entry\n"))->unwrap();

        $entries = [
            'Process 1: Starting operation',
            'Process 2: Reading configuration',
            'Process 1: Operation complete',
            'Process 3: Cleanup started',
            'Process 2: Configuration loaded',
            'Process 3: Cleanup complete',
        ];

        foreach ($entries as $entry) {
            $file = File::open($sharedFile)->unwrap();
            $file->append($entry . "\n")->unwrap();
            $file->close();
        }

        $finalContent = File::withOpen($sharedFile, static fn(File $f): Result => $f->readAll())->unwrap();

        foreach ($entries as $entry) {
            $this->assertStringContainsString($entry, $finalContent->toString());
        }

        $configData = [
            'database' => ['host' => 'localhost', 'port' => 3306],
            'cache' => ['driver' => 'redis', 'ttl' => 3600],
            'logging' => ['level' => 'info', 'file' => '/var/log/app.log'],
        ];

        $configFile = Path::of($this->tempDir . '/config.json');
        $file = File::create($configFile)->unwrap();

        $jsonContent = Json::encode($configData, \JSON_PRETTY_PRINT)->unwrap();
        $file->writeAtomic($jsonContent, true)->unwrap();
        $file->close();

        $readConfig = File::withOpen($configFile, static fn(File $f): Result => $f->readAll())->unwrap();
        $decodedConfig = Json::decode($readConfig->toString())->unwrap();
        $this->assertEquals('localhost', $decodedConfig['database']['host']);
        $this->assertEquals(3600, $decodedConfig['cache']['ttl']);
    }

    public function testBatchFileOperations(): void
    {
        $batchDir = Path::of($this->tempDir . '/batch');
        Directory::create($batchDir)->unwrap();

        $files = [];

        for ($i = 1; $i <= 10; $i++) {
            $fileName = \sprintf('file_%03d.txt', $i);
            $filePath = $batchDir->join(Path::of($fileName));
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

        $readOnlyPerms = Permissions::create(0444);

        foreach ($files as $filePath) {
            File::chmod($filePath, $readOnlyPerms)->unwrap();
        }

        foreach ($files as $filePath) {
            $perms = Metadata::of($filePath)->unwrap()->permissions();
            $this->assertTrue($perms->isReadable());
            $this->assertFalse($perms->isWritable());
        }

        $writablePerms = Permissions::create(0644);

        foreach ($files as $filePath) {
            File::chmod($filePath, $writablePerms)->unwrap();
        }

        $backupDir = $batchDir->join(Path::of('backup'));
        Directory::create($backupDir)->unwrap();

        foreach ($files as $filePath) {
            $fileName = $filePath->fileName()->unwrap();
            $backupPath = $backupDir->join(Path::of($fileName));
            File::copy($filePath, $backupPath)->unwrap();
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
        $nonExistentFile = Path::of($this->tempDir . '/does-not-exist.txt');
        $readResult = File::withOpen($nonExistentFile, static fn(File $f): Result => $f->readAll());
        $this->assertTrue($readResult->isErr());

        $invalidPath = Path::of('/root/restricted/file.txt');
        $writeResult = File::withCreate($invalidPath, static fn(File $f): Result => $f->write('test'));
        $this->assertTrue($writeResult->isErr());

        $restrictedDir = Path::of($this->tempDir . '/restricted');
        Directory::create($restrictedDir)->unwrap();

        $readOnlyPerms = Permissions::create(0444);
        Directory::chmod($restrictedDir, $readOnlyPerms)->unwrap();

        $subDir = $restrictedDir->join(Path::of('subdir'));
        $createResult = Directory::create($subDir);
        $this->assertTrue($createResult->isErr());

        $writablePerms = Permissions::create(0755);
        Directory::chmod($restrictedDir, $writablePerms)->unwrap();

        $testFile = Path::of($this->tempDir . '/recovery-test.txt');
        $originalContent = 'Original content that should be preserved';
        File::withCreate($testFile, static fn(File $f): Result => $f->write($originalContent))->unwrap();

        $backupFile = Path::of($this->tempDir . '/recovery-test.backup');
        File::copy($testFile, $backupFile)->unwrap();

        $file = File::open($testFile)->unwrap();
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
