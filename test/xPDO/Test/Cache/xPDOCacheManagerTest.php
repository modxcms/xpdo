<?php
/**
 * This file is part of the xPDO package.
 *
 * Copyright (c) Jason Coward <jason@opengeek.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace xPDO\Test\Cache;

use xPDO\Cache\xPDOCacheManager;
use xPDO\TestCase;

/**
 * Tests related to basic xPDOCacheManager methods
 *
 * @package xPDO\Test\Cache
 */
class xPDOCacheManagerTest extends TestCase
{
    /**
     * Test that the default file permissions are derived from the umask.
     *
     * @dataProvider providerFilePermissions
     *
     * @param int $umask
     * @param int $expected
     */
    public function testGetFilePermissions($umask, $expected)
    {
        $previous = umask($umask);
        try {
            $cacheManager = new xPDOCacheManager($this->xpdo);
        } finally {
            umask($previous);
        }
        $this->assertSame(decoct($expected), decoct($cacheManager->getFilePermissions()));
    }

    public function providerFilePermissions()
    {
        return array(
            array(0000, 0666),
            array(0002, 0664),
            array(0022, 0644),
            array(0027, 0640),
            array(0077, 0600),
            array(0277, 0400),
        );
    }

    /**
     * Test writing a directory tree structure to the filesystem.
     *
     * @dataProvider providerWriteTree
     *
     * @param string $path
     * @param array $options
     */
    public function testWriteTree($path, $options)
    {
        $path = self::$properties['xpdo_test_path'] . "fs/{$path}";
        $result = $this->xpdo->getCacheManager()->writeTree($path, $options);
        $this->assertTrue($result, 'Error writing directory tree to filesystem');
    }

    public function providerWriteTree()
    {
        return array(
            array('test', array()),
            array('test/', array()),
            array('test/dirA', array()),
            array('test/dirB/', array()),
            array('test/dirA/subdirA', array()),
            array('test/dirA/subdirB/', array()),
        );
    }

    /**
     * Test copying a directory and it's contents on the filesystem.
     *
     * @dataProvider providerCopyTree
     *
     * @param string $source
     * @param string $target
     * @param array $options
     * @param array $expected
     */
    public function testCopyTree($source, $target, $options, $expected)
    {
        $source = self::$properties['xpdo_test_path'] . "fs/{$source}";
        $target = self::$properties['xpdo_test_path'] . "fs/{$target}";
        $modifiedExpected = [];
        foreach ($expected as $idx => $path) {
            $modifiedExpected[$idx] = self::$properties['xpdo_test_path'] . 'fs/' . $path;
        }
        sort($modifiedExpected);
        $result = $this->xpdo->getCacheManager()->copyTree($source, $target, $options);
        sort($result);
        $this->assertEquals($modifiedExpected, $result, 'Error copying directory tree on filesystem');
    }

    public function providerCopyTree()
    {
        return array(
            array(
                'test/dirA',
                'copy/',
                array(),
                array(
                    "copy/subdirA",
                    "copy/subdirB",
                    "copy",
                )
            ),
        );
    }

    /**
     * Test deleting a directory from the filesystem.
     *
     * @dataProvider providerDeleteTree
     *
     * @param string $path
     * @param array $options
     * @param array $expected
     */
    public function testDeleteTree($path, $options, $expected)
    {
        $path = self::$properties['xpdo_test_path'] . "fs/{$path}";
        $modifiedExpected = [];
        foreach ($expected as $idx => $dir) {
            $modifiedExpected[$idx] = self::$properties['xpdo_test_path'] . 'fs/' . $dir;
        }
        sort($modifiedExpected);
        $result = $this->xpdo->getCacheManager()->deleteTree($path, $options);
        sort($result);
        $this->assertEquals($modifiedExpected, $result, 'Error deleting directory tree from filesystem');
    }

    public function providerDeleteTree()
    {
        return array(
            array(
                'test/dirA',
                array('deleteTop' => false, 'skipDirs' => false, 'extensions' => array()),
                array(
                    "test/dirA/subdirA/",
                    "test/dirA/subdirB/",
                )
            ),
            array(
                'test/dirB/',
                array('deleteTop' => false, 'skipDirs' => false, 'extensions' => array()),
                array()
            ),
            array(
                'copy/',
                array('deleteTop' => true, 'skipDirs' => false, 'extensions' => array()),
                array(
                    "copy/subdirA/",
                    "copy/subdirB/",
                    "copy/",
                )
            ),
            array(
                'test/dirA',
                array('deleteTop' => true, 'skipDirs' => false, 'extensions' => array()),
                array(
                    "test/dirA/",
                )
            ),
            array(
                'test/dirB',
                array('deleteTop' => true, 'skipDirs' => false, 'extensions' => array()),
                array(
                    "test/dirB/",
                )
            ),
            array(
                'test/',
                array('deleteTop' => true, 'skipDirs' => false, 'extensions' => array()),
                array(
                    "test/",
                )
            ),
        );
    }
}
