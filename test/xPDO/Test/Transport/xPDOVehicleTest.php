<?php
/*
 * The file is part of the xPDO package.
 *
 * Copyright (c) Jason Coward <jason@opengeek.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace xPDO\Test\Transport;


use xPDO\Test\Sample\xPDOSample;
use xPDO\TestCase;
use xPDO\Transport\xPDOObjectVehicle;
use xPDO\Transport\xPDOTransport;

class xPDOVehicleTest extends TestCase
{
    public function testPutDoesNotAddPackageForNamespacedClass()
    {
        $transport = new xPDOTransport($this->xpdo, uniqid('transport-'), self::$properties['xpdo_test_path'] . 'fs/transport/');

        $object = $this->xpdo->newObject(xPDOSample::class);

        $vehicle = new xPDOObjectVehicle();
        $vehicle->put($transport, $object);

        $this->assertEmpty($vehicle->payload['package']);
    }

    /**
     * A file resolver must fail when any file in the resolved tree could not be copied.
     */
    public function testResolveReturnsFalseWhenFileCopyFails()
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('Read-only target files are not enforced on Windows.');
        }
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('File permissions are not enforced for root.');
        }
        $base = self::$properties['xpdo_test_path'] . 'fs/resolve-' . uniqid() . '/';
        $source = $base . 'source/';
        $target = $base . 'target/';
        $cacheManager = $this->xpdo->getCacheManager();
        $cacheManager->writeTree($source);
        $cacheManager->writeTree($target);
        file_put_contents($source . 'blocked.txt', 'blocked');
        file_put_contents($target . 'blocked.txt', 'existing');
        chmod($target . 'blocked.txt', 0444);
        $transport = new xPDOTransport($this->xpdo, 'test-package-1.0.0-pl', $base);
        $vehicle = new xPDOObjectVehicle();
        $vehicle->payload = array(
            'class' => xPDOSample::class,
            'signature' => 'test-signature',
            'resolve' => array(
                array(
                    'type' => 'file',
                    'body' => json_encode(array(
                        'name' => 'source',
                        'source' => 'source/',
                        'target' => 'return ' . var_export($target, true) . ';',
                    )),
                ),
            ),
        );
        $object = $this->xpdo->newObject(xPDOSample::class);
        try {
            $resolved = $vehicle->resolve($transport, $object, array(
                xPDOTransport::PACKAGE_ACTION => xPDOTransport::ACTION_INSTALL,
                'guid' => 'test-guid',
            ));
        } finally {
            @chmod($target . 'blocked.txt', 0644);
            $cacheManager->deleteTree($base, array('deleteTop' => true, 'skipDirs' => false, 'extensions' => array()));
        }
        $this->assertFalse($resolved);
    }
}
