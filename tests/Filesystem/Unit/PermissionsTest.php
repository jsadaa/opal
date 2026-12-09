<?php

declare(strict_types = 1);

namespace Opal\Tests\Filesystem\Unit;

use Opal\Filesystem\Permissions;
use PHPUnit\Framework\TestCase;

final class PermissionsTest extends TestCase
{
    public function testFromWithDefaultMode(): void
    {
        $permissions = Permissions::from();
        $this->assertEquals(0644, $permissions->mode());
    }

    public function testFromWithSpecificMode(): void
    {
        $permissions = Permissions::from(0755);
        $this->assertEquals(0755, $permissions->mode());
    }

    public function testIsReadable(): void
    {
        $readablePerms = Permissions::from(0644);
        $this->assertTrue($readablePerms->isReadable());

        $readablePerms2 = Permissions::from(0444);
        $this->assertTrue($readablePerms2->isReadable());

        $nonReadablePerms = Permissions::from(0000);
        $this->assertFalse($nonReadablePerms->isReadable());

        $nonReadablePerms2 = Permissions::from(0200);
        $this->assertFalse($nonReadablePerms2->isReadable());
    }

    public function testIsWritable(): void
    {
        $writablePerms = Permissions::from(0644);
        $this->assertTrue($writablePerms->isWritable());

        $writablePerms2 = Permissions::from(0200);
        $this->assertTrue($writablePerms2->isWritable());

        $nonWritablePerms = Permissions::from(0444);
        $this->assertFalse($nonWritablePerms->isWritable());

        $nonWritablePerms2 = Permissions::from(0000);
        $this->assertFalse($nonWritablePerms2->isWritable());
    }

    public function testIsExecutable(): void
    {
        $executablePerms = Permissions::from(0755);
        $this->assertTrue($executablePerms->isExecutable());

        $executablePerms2 = Permissions::from(0111);
        $this->assertTrue($executablePerms2->isExecutable());

        $nonExecutablePerms = Permissions::from(0644);
        $this->assertFalse($nonExecutablePerms->isExecutable());

        $nonExecutablePerms2 = Permissions::from(0000);
        $this->assertFalse($nonExecutablePerms2->isExecutable());
    }

    public function testWithMode(): void
    {
        $permissions = Permissions::from(0644);
        $this->assertEquals(0644, $permissions->mode());

        $newPermissions = $permissions->withMode(0755);
        $this->assertEquals(0755, $newPermissions->mode());

        $readOnlyPermissions = $permissions->withMode(0444);
        $this->assertEquals(0444, $readOnlyPermissions->mode());
    }

    public function testWithModeAffectsPermissionChecks(): void
    {
        $permissions = Permissions::from(0644);
        $this->assertTrue($permissions->isReadable());
        $this->assertTrue($permissions->isWritable());
        $this->assertFalse($permissions->isExecutable());

        $executablePermissions = $permissions->withMode(0755);
        $this->assertTrue($executablePermissions->isReadable());
        $this->assertTrue($executablePermissions->isWritable());
        $this->assertTrue($executablePermissions->isExecutable());

        $readOnlyPermissions = $permissions->withMode(0444);
        $this->assertTrue($readOnlyPermissions->isReadable());
        $this->assertFalse($readOnlyPermissions->isWritable());
        $this->assertFalse($readOnlyPermissions->isExecutable());
    }

    public function testPermissionBitMasks(): void
    {
        $permissions = Permissions::from(0764);

        $this->assertTrue($permissions->isReadable());
        $this->assertTrue($permissions->isWritable());
        $this->assertTrue($permissions->isExecutable());

        $permissions = Permissions::from(0640);

        $this->assertTrue($permissions->isReadable());
        $this->assertTrue($permissions->isWritable());
        $this->assertFalse($permissions->isExecutable());

        $permissions = Permissions::from(0555);

        $this->assertTrue($permissions->isReadable());
        $this->assertFalse($permissions->isWritable());
        $this->assertTrue($permissions->isExecutable());
    }

    public function testEdgeCasePermissions(): void
    {
        $noPerms = Permissions::from(0000);
        $this->assertFalse($noPerms->isReadable());
        $this->assertFalse($noPerms->isWritable());
        $this->assertFalse($noPerms->isExecutable());

        $allPerms = Permissions::from(0777);
        $this->assertTrue($allPerms->isReadable());
        $this->assertTrue($allPerms->isWritable());
        $this->assertTrue($allPerms->isExecutable());

        $execOnly = Permissions::from(0111);
        $this->assertFalse($execOnly->isReadable());
        $this->assertFalse($execOnly->isWritable());
        $this->assertTrue($execOnly->isExecutable());

        $writeOnly = Permissions::from(0222);
        $this->assertFalse($writeOnly->isReadable());
        $this->assertTrue($writeOnly->isWritable());
        $this->assertFalse($writeOnly->isExecutable());

        $readOnly = Permissions::from(0444);
        $this->assertTrue($readOnly->isReadable());
        $this->assertFalse($readOnly->isWritable());
        $this->assertFalse($readOnly->isExecutable());
    }
}
