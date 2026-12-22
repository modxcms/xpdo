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
use xPDO\Transport\xPDOFileVehicle;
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
            $this->markTestSkipped('Source file permissions are not enforced on Windows.');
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
        chmod($source . 'blocked.txt', 0000);
        if (is_readable($source . 'blocked.txt')) {
            chmod($source . 'blocked.txt', 0644);
            $cacheManager->deleteTree($base, array('deleteTop' => true, 'skipDirs' => false, 'extensions' => array()));
            $this->markTestSkipped('File permissions are not enforced on this filesystem.');
        }
        $transport = new xPDOTransport($this->xpdo, 'test-package-1.0.0-pl', $base);
        $vehicle = new xPDOObjectVehicle();
        $vehicle->payload = array(
            'class' => xPDOSample::class,
            'signature' => 'test-signature',
            'resolve' => array(
                $this->fileResolver('source/', $target),
            ),
        );
        $object = $this->xpdo->newObject(xPDOSample::class);
        try {
            $resolved = $vehicle->resolve($transport, $object, array(
                xPDOTransport::PACKAGE_ACTION => xPDOTransport::ACTION_INSTALL,
                'guid' => 'test-guid',
            ));
        } finally {
            @chmod($source . 'blocked.txt', 0644);
            $cacheManager->deleteTree($base, array('deleteTop' => true, 'skipDirs' => false, 'extensions' => array()));
        }
        $this->assertFalse($resolved);
    }

    /**
     * An empty resolve array means there is nothing to resolve, which is a success.
     */
    public function testResolveReturnsTrueWhenResolveArrayIsEmpty()
    {
        $base = self::$properties['xpdo_test_path'] . 'fs/resolve-' . uniqid() . '/';
        $transport = new xPDOTransport($this->xpdo, 'test-package-1.0.0-pl', $base);
        $vehicle = new xPDOObjectVehicle();
        $vehicle->payload = array(
            'class' => xPDOSample::class,
            'signature' => 'test-signature',
            'resolve' => array(),
        );
        $object = $this->xpdo->newObject(xPDOSample::class);
        $this->assertTrue($vehicle->resolve($transport, $object, array(
            xPDOTransport::PACKAGE_ACTION => xPDOTransport::ACTION_INSTALL,
        )));
    }

    /**
     * Every resolver result must count; a later success must not mask an earlier failure.
     *
     * @dataProvider providerResolveFailurePosition
     */
    public function testResolveAggregatesEveryResolver($failureFirst)
    {
        $base = self::$properties['xpdo_test_path'] . 'fs/resolve-' . uniqid() . '/';
        $source = $base . 'source/';
        $target = $base . 'target/';
        $cacheManager = $this->xpdo->getCacheManager();
        $cacheManager->writeTree($source);
        $cacheManager->writeTree($target);
        file_put_contents($source . 'file.txt', 'file');
        $resolvers = array(
            $this->fileResolver('missing/', $target),
            $this->fileResolver('source/', $target),
        );
        if (!$failureFirst) {
            $resolvers = array_reverse($resolvers);
        }
        $transport = new xPDOTransport($this->xpdo, 'test-package-1.0.0-pl', $base);
        $vehicle = new xPDOObjectVehicle();
        $vehicle->payload = array(
            'class' => xPDOSample::class,
            'signature' => 'test-signature',
            'resolve' => $resolvers,
        );
        $object = $this->xpdo->newObject(xPDOSample::class);
        try {
            $resolved = $vehicle->resolve($transport, $object, array(
                xPDOTransport::PACKAGE_ACTION => xPDOTransport::ACTION_INSTALL,
                'guid' => 'test-guid',
            ));
        } finally {
            $cacheManager->deleteTree($base, array('deleteTop' => true, 'skipDirs' => false, 'extensions' => array()));
        }
        $this->assertFalse($resolved);
    }

    public function providerResolveFailurePosition()
    {
        return array(
            'failure first' => array(true),
            'failure last' => array(false),
        );
    }

    /**
     * A file vehicle must fail when its resolver fails, even if the files were copied.
     */
    public function testFileVehicleFailsWhenResolverFails()
    {
        $base = self::$properties['xpdo_test_path'] . 'fs/file-vehicle-' . uniqid() . '/';
        $source = $base . 'source/';
        $target = $base . 'target/';
        $cacheManager = $this->xpdo->getCacheManager();
        $cacheManager->writeTree($source);
        $cacheManager->writeTree($target);
        file_put_contents($source . 'file.txt', 'file');
        $transport = new xPDOTransport($this->xpdo, 'test-package-1.0.0-pl', $base);
        $vehicle = new xPDOTestFileVehicle();
        $vehicle->payload = array(
            'class' => 'xPDO\\Transport\\xPDOFileVehicle',
            'signature' => 'test-signature',
            'guid' => 'test-guid',
            'object' => array(
                'source' => 'source/',
                'target' => 'return ' . var_export($target, true) . ';',
                'name' => 'source',
            ),
            'resolve' => array(
                $this->fileResolver('missing/', $target),
            ),
        );
        try {
            $installed = $vehicle->installFiles($transport, array(
                xPDOTransport::PACKAGE_ACTION => xPDOTransport::ACTION_INSTALL,
            ));
        } finally {
            $cacheManager->deleteTree($base, array('deleteTop' => true, 'skipDirs' => false, 'extensions' => array()));
        }
        $this->assertFalse($installed);
    }

    /**
     * @param string $source
     * @param string $target
     * @return array
     */
    private function fileResolver($source, $target)
    {
        return array(
            'type' => 'file',
            'body' => json_encode(array(
                'name' => basename($source),
                'source' => $source,
                'target' => 'return ' . var_export($target, true) . ';',
            )),
        );
    }
}

class xPDOTestFileVehicle extends xPDOFileVehicle
{
    public function installFiles(& $transport, $options)
    {
        return $this->_installFiles($transport, $options);
    }
}
