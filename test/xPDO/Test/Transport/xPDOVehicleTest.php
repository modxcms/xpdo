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
     * @dataProvider providerFileVehicleResolver
     */
    public function testFileVehicleResolverRequiresSuccessfulInstall($skipFiles, $sourceExists, $expected)
    {
        $root = self::$properties['xpdo_test_path'] . 'fs/vehicle-' . uniqid() . '/';
        $manager = $this->xpdo->getCacheManager();
        $transport = new xPDOTransport($this->xpdo, 'test-1.0.0', $root);
        $vehicle = new class extends \xPDO\Transport\xPDOFileVehicle {
            public $resolveCalls = 0;
            public function resolve(&$transport, &$object, $options = array())
            {
                ++$this->resolveCalls;
                return true;
            }
        };
        try {
            $this->assertTrue($manager->writeTree($root . 'target'));
            if ($sourceExists) {
                $this->assertNotFalse(file_put_contents($root . 'source.txt', 'source'));
            }
            $vehicle->payload = array(
                'object' => array(
                    'source' => 'source.txt',
                    'target' => 'return ' . var_export($root . 'target/result.txt', true) . ';',
                    'name' => '',
                ),
                xPDOTransport::INSTALL_FILES => !$skipFiles,
                xPDOTransport::PREEXISTING_MODE => xPDOTransport::REMOVE_PREEXISTING,
            );
            $this->assertSame($expected, $vehicle->install($transport, array()));
            $this->assertSame($expected ? 1 : 0, $vehicle->resolveCalls);
        } finally {
            $manager->deleteTree($root, array('deleteTop' => true));
        }
    }

    public function providerFileVehicleResolver()
    {
        return array(
            'missing source' => array(false, false, false),
            'successful copy' => array(false, true, true),
            'intentional skip' => array(true, false, true),
        );
    }
}