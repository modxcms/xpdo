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
     * @dataProvider providerInstallResult
     */
    public function testInstallResult($results, $abort, $expected, $expectedCalls)
    {
        $transport = new class($this->xpdo, 'test-1.0.0', '') extends xPDOTransport {
            public $results = array();
            public $abort = false;
            public $calls = 0;

            public function get($objFile, $options = array())
            {
                ++$this->calls;
                $vehicle = new class extends \xPDO\Transport\xPDOVehicle {
                    public $result;
                    public function install(&$transport, $options) { return $this->result; }
                    public function uninstall(&$transport, $options) { return true; }
                };
                $vehicle->result = $this->results[$objFile];
                $vehicle->payload = array(
                    'guid' => $objFile,
                    xPDOTransport::ABORT_INSTALL_ON_VEHICLE_FAIL => $this->abort,
                );
                return $vehicle;
            }
        };
        $transport->results = $results;
        $transport->abort = $abort;
        foreach ($results as $index => $result) {
            $transport->vehicles[] = array('filename' => $index);
        }
        $this->assertSame($expected, $transport->install());
        $this->assertSame($expectedCalls, $transport->calls);
    }

    /**
     * @dataProvider providerScriptInstallResult
     */
    public function testScriptInstallResult($script, $expected)
    {
        $file = tempnam(sys_get_temp_dir(), 'xpdo-script-');
        $this->assertNotFalse($file);
        try {
            $this->assertNotFalse(file_put_contents($file, $script));
            $transport = new class($this->xpdo, 'test-1.0.0', dirname($file) . DIRECTORY_SEPARATOR) extends xPDOTransport {
                public $scriptVehicle;
                public function get($objFile, $options = array())
                {
                    return $this->scriptVehicle;
                }
            };
            $vehicle = new \xPDO\Transport\xPDOScriptVehicle();
            $vehicle->payload = array(
                'guid' => 'script',
                'object' => array('source' => basename($file)),
            );
            $transport->scriptVehicle = $vehicle;
            $transport->vehicles[] = array('filename' => 'script');
            $this->assertSame($expected, $transport->install());
        } finally {
            unlink($file);
        }
    }

    public function providerScriptInstallResult()
    {
        return array(
            'implicit return' => array('<?php /* no explicit return */', true),
            'explicit true' => array('<?php return true;', true),
            'explicit false' => array('<?php return false;', false),
        );
    }

    public function providerInstallResult()
    {
        return array(
            'all failed' => array(array(false, false), false, false, 2),
            'all succeeded' => array(array(true, true), false, true, 2),
            'mixed non-aborting' => array(array(false, true), false, true, 2),
            'abort on failure' => array(array(false, true), true, false, 1),
            'empty package' => array(array(), false, false, 0),
        );
    }
}
