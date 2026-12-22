<?php
/**
 * This file is part of the xPDO package.
 *
 * Copyright (c) Jason Coward <jason@opengeek.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace xPDO\Test\Transport;

use xPDO\TestCase;
use xPDO\Transport\xPDOTransport;
use xPDO\Transport\xPDOVehicle;

/**
 * Tests related to xPDOTransport
 *
 * @package xPDO\Test\Transport
 */
class xPDOTransportTest extends TestCase {
    /**
     * Test xPDOTransport::satisfies()
     *
     * @param string $version
     * @param string $constraint
     * @param bool $expected
     * @dataProvider providerSatisfies
     */
    public function testSatisfies($version, $constraint, $expected) {
        $this->assertEquals($expected, xPDOTransport::satisfies($version, $constraint));
    }
    public function providerSatisfies() {
        return array(
            array('1.0.0', '~1.0', true),
            array('1.0.0', '~1.1', false),
            array('1.0.0', '>=0.9,<2.0', true),
            array('3.2.1', '3.*', true),
            array('3.2.1', '3.1.*', false),
            array('3.2.1', '3.2.*', true),
            array('3.2.1', '3.2.1', true),
            array('3.2.1', '3.2.2', false),
        );
    }

    /**
     * Test xPDOTransport::nextSignificantRelease()
     *
     * @param string $version
     * @param string $expected
     * @dataProvider providerNextSignificantRelease
     */
    public function testNextSignificantRelease($version, $expected) {
        $this->assertEquals($expected, xPDOTransport::nextSignificantRelease($version));
    }
    public function providerNextSignificantRelease() {
        return array(
            array('1.2.3', '1.3'),
            array('1.0', '2.0'),
            array('2.10.11-rc-12', '2.11'),
            array('0.10-rc1', '1.0'),
            array('0.10.1-pl', '0.11'),
        );
    }

    /**
     * A transport where every vehicle succeeds must report success.
     */
    public function testInstallReturnsTrueWhenAllVehiclesSucceed()
    {
        $transport = $this->createTransportWithVehicle('xPDOTestSuccessfulVehicle', 'successful-vehicle');
        try {
            $this->assertTrue($transport->install());
        } finally {
            $this->xpdo->getCacheManager()->deleteTree($transport->path, array('deleteTop' => true, 'skipDirs' => false, 'extensions' => array()));
        }
    }

    /**
     * A transport with a failed vehicle must not report success.
     */
    public function testInstallReturnsFalseWhenAnyVehicleFails()
    {
        $transport = $this->createTransportWithVehicle('xPDOTestFailingVehicle', 'failing-vehicle');
        try {
            $this->assertFalse($transport->install());
        } finally {
            $this->xpdo->getCacheManager()->deleteTree($transport->path, array('deleteTop' => true, 'skipDirs' => false, 'extensions' => array()));
        }
    }

    /**
     * A successful vehicle must not mask another failed vehicle.
     */
    public function testInstallReturnsFalseWhenVehiclesAreMixed()
    {
        $transport = $this->createTransportWithVehicles(array(
            array('xPDOTestSuccessfulVehicle', 'successful-vehicle'),
            array('xPDOTestFailingVehicle', 'failing-vehicle'),
        ));
        try {
            $this->assertFalse($transport->install());
        } finally {
            $this->xpdo->getCacheManager()->deleteTree($transport->path, array('deleteTop' => true, 'skipDirs' => false, 'extensions' => array()));
        }
    }

    /**
     * A vehicle returning a non-boolean falsy value must count as a failure.
     */
    public function testInstallReturnsFalseWhenVehicleReturnsNull()
    {
        $transport = $this->createTransportWithVehicle('xPDOTestNullVehicle', 'null-vehicle');
        try {
            $this->assertFalse($transport->install());
        } finally {
            $this->xpdo->getCacheManager()->deleteTree($transport->path, array('deleteTop' => true, 'skipDirs' => false, 'extensions' => array()));
        }
    }

    /**
     * @param string $vehicleClass
     * @param string $guid
     * @return xPDOTransport
     */
    private function createTransportWithVehicle($vehicleClass, $guid)
    {
        return $this->createTransportWithVehicles(array(array($vehicleClass, $guid)));
    }

    /**
     * @param array $vehicles List of array($vehicleClass, $guid) pairs.
     * @return xPDOTransport
     */
    private function createTransportWithVehicles(array $vehicles)
    {
        $path = self::$properties['xpdo_test_path'] . 'fs/transport-' . uniqid() . '/';
        $transport = new xPDOTransport($this->xpdo, 'test-package-1.0.0-pl', $path);
        foreach ($vehicles as $vehicleData) {
            list($vehicleClass, $guid) = $vehicleData;
            $vehicleFqcn = __NAMESPACE__ . '\\' . $vehicleClass;
            $vehicle = new $vehicleFqcn();
            $vehicle->payload = array(
                'guid' => $guid,
                'vehicle_package' => 'xPDO\\Test\\Transport',
                'vehicle_class' => $vehicleClass,
                'class' => $vehicleClass,
                'filename' => 'vehicle.payload.php',
            );
            $transport->registerVehicle($vehicle);
            $vehiclePath = $path . $transport->signature . '/' . $vehicleClass . '/';
            $this->xpdo->getCacheManager()->writeTree($vehiclePath);
            file_put_contents($vehiclePath . 'vehicle.payload.php', "<?php return array('guid' => " . var_export($guid, true) . ");");
        }
        return $transport;
    }
}

class xPDOTestSuccessfulVehicle extends xPDOVehicle
{
    public function install(& $transport, $options)
    {
        return true;
    }

    public function uninstall(& $transport, $options)
    {
        return true;
    }
}

class xPDOTestFailingVehicle extends xPDOVehicle
{
    public function install(& $transport, $options)
    {
        return false;
    }

    public function uninstall(& $transport, $options)
    {
        return true;
    }
}

class xPDOTestNullVehicle extends xPDOVehicle
{
    public function install(& $transport, $options)
    {
        return null;
    }

    public function uninstall(& $transport, $options)
    {
        return true;
    }
}
