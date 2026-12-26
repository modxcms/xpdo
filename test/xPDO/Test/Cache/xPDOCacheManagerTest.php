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

use xPDO\TestCase;

/**
 * Tests related to basic xPDOCacheManager methods
 *
 * @package xPDO\Test\Cache
 */
class xPDOCacheManagerTest extends TestCase
{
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
     * @dataProvider providerPartialCopyFailure
     */
    public function testCopyTreeReportsPartialFailure($nested)
    {
        $root = self::$properties['xpdo_test_path'] . 'fs/partial-copy-' . uniqid();
        $source = $root . '/source';
        $target = $root . '/target';
        $manager = new class($this->xpdo) extends \xPDO\Cache\xPDOCacheManager {
            public function copyFile($source, $target, $options = array())
            {
                if (basename($source) === 'blocked.txt') {
                    return false;
                }
                return parent::copyFile($source, $target, $options);
            }
        };

        try {
            $this->assertTrue($manager->writeTree($source . '/nested'));
            $this->assertNotFalse(file_put_contents($source . '/ok.txt', 'ok'));
            $this->assertNotFalse(file_put_contents($source . '/nested/ok.txt', 'nested'));
            $blocked = $source . ($nested ? '/nested' : '') . '/blocked.txt';
            $this->assertNotFalse(file_put_contents($blocked, 'blocked'));

            $this->assertFalse($manager->copyTree($source, $target));
            $this->assertSame('ok', file_get_contents($target . '/ok.txt'));
            $this->assertSame('nested', file_get_contents($target . '/nested/ok.txt'));
        } finally {
            $manager->deleteTree($root, array('deleteTop' => true));
        }
    }

    public function providerPartialCopyFailure()
    {
        return array(
            'direct file failure' => array(false),
            'nested file failure' => array(true),
        );
    }

    public function testCopyTreeSkipsNewerDestinationWithoutReportingFailure()
    {
        $root = self::$properties['xpdo_test_path'] . 'fs/newer-copy-' . uniqid();
        $source = $root . '/source';
        $target = $root . '/target';
        $manager = $this->xpdo->getCacheManager();

        try {
            $this->assertTrue($manager->writeTree($source));
            $this->assertTrue($manager->writeTree($target));
            $this->assertNotFalse(file_put_contents($source . '/newer.txt', 'old'));
            $this->assertNotFalse(file_put_contents($target . '/newer.txt', 'new'));
            $this->assertNotFalse(file_put_contents($source . '/copy.txt', 'copy'));
            $this->assertTrue(touch($source . '/newer.txt', time() - 120));
            $this->assertTrue(touch($target . '/newer.txt', time() - 60));
            clearstatcache();

            $result = $manager->copyTree($source, $target, array('copy_newer_only' => true));
            $this->assertIsArray($result);
            sort($result);
            $this->assertSame(array($target, $target . '/copy.txt'), $result);
            $this->assertSame('new', file_get_contents($target . '/newer.txt'));
            $this->assertSame('copy', file_get_contents($target . '/copy.txt'));
        } finally {
            $manager->deleteTree($root, array('deleteTop' => true));
        }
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
