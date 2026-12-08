<?php

/**
 * -------------------------------------------------------------------------
 * JAMF plugin for GLPI
 * -------------------------------------------------------------------------
 *
 * LICENSE
 *
 * This file is part of JAMF plugin for GLPI.
 *
 * JAMF plugin for GLPI is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * JAMF plugin for GLPI is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with JAMF plugin for GLPI. If not, see <http://www.gnu.org/licenses/>.
 * -------------------------------------------------------------------------
 * @copyright Copyright (C) 2024-2025 by Teclib'
 * @copyright Copyright (C) 2019-2024 by Curtis Conard
 * @license   GPLv2 https://www.gnu.org/licenses/gpl-2.0.html
 * @link      https://github.com/pluginsGLPI/jamf
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Jamf\Tests\units;

use Computer;
use DBmysql;
use GlpiPlugin\Jamf\Tests\AbstractDBTest;
use GlpiPlugin\Jamf\Tests\PluginJamfMobileTestSync;
use Phone;
use PluginJamfAbstractDevice;
use PluginJamfExtensionAttribute;
use PluginJamfExtField;
use PluginJamfImport;
use PluginJamfItem_ExtensionAttribute;
use PluginJamfMobileDevice;
use PluginJamfSync;
use ReflectionClass;
use PHPUnit\Framework\Attributes\DataProvider;

class PluginJamfMobileSync extends AbstractDBTest
{
    public function testDiscover()
    {
        /** @var DBmysql $DB */
        global $DB;

        PluginJamfMobileTestSync::discover();

        $iterator = $DB->request([
            'FROM' => PluginJamfImport::getTable(),
        ]);

        $this->assertEquals(6, $iterator->count());
    }

    public function testSyncExtensionAttributeDefinitions()
    {
        /** @var DBmysql $DB */
        global $DB;

        PluginJamfMobileTestSync::syncExtensionAttributeDefinitions();

        $iterator = $DB->request([
            'FROM'  => PluginJamfExtensionAttribute::getTable(),
            'WHERE' => [
                'jamf_type' => 'MobileDevice',
            ],
        ]);
        $this->assertEquals(1, $iterator->count());

        // Make sure syncing again does not cause duplicates
        PluginJamfMobileTestSync::syncExtensionAttributeDefinitions();

        $iterator = $DB->request([
            'FROM'  => PluginJamfExtensionAttribute::getTable(),
            'WHERE' => [
                'jamf_type' => 'MobileDevice',
            ],
        ]);
        $this->assertEquals(1, $iterator->count());
    }

    public function testImportAsComputer()
    {
        /** @var DBmysql $DB */
        global $DB;

        // Force sync extension attribute definitions
        PluginJamfMobileTestSync::syncExtensionAttributeDefinitions();

        PluginJamfMobileTestSync::import('Computer', 5, false);

        // Make sure the computer was created
        $iterator = $DB->request([
            'FROM'  => Computer::getTable(),
            'WHERE' => [
                'name' => 'Test iPad 3',
            ],
        ]);
        $this->assertEquals(1, $iterator->count());
        $item = $iterator->current();

        // Make sure the new computer is linked properly
        $link_iterator = $DB->request([
            'SELECT'    => [PluginJamfMobileDevice::getTable() . '.id', 'udid', 'managed', 'supervised', 'activation_lock_enabled', 'lost_mode_enabled'],
            'FROM'      => 'glpi_plugin_jamf_devices',
            'LEFT JOIN' => [
                PluginJamfMobileDevice::getTable() => [
                    'ON' => [
                        PluginJamfMobileDevice::getTable() => 'glpi_plugin_jamf_devices_id',
                        'glpi_plugin_jamf_devices'         => 'id',
                    ],
                ],
            ],
            'WHERE' => [
                'itemtype' => 'Computer',
                'items_id' => $item['id'],
            ],
        ]);
        $this->assertEquals(1, $link_iterator->count());
        $link = $link_iterator->current();
        $this->assertEquals('1aec6610a9401d2cc47cb55e1a2f7b500ab75864', $link['udid']);
        $this->assertEquals(1, $link['managed']);
        $this->assertEquals(1, $link['supervised']);
        $this->assertEquals(0, $link['activation_lock_enabled']);
        // No clue why 'Version' is mispelled, but that is how it is directly from Jamf Pro
        $this->assertEquals('Unsupported OS Versione', $link['lost_mode_enabled']);

        $ext_attr_iterator = $DB->request([
            'FROM'  => PluginJamfItem_ExtensionAttribute::getTable(),
            'WHERE' => [
                'itemtype' => PluginJamfMobileDevice::class,
                'items_id' => $link['id'],
            ],
        ]);
        $this->assertEquals(1, $ext_attr_iterator->count());
    }

    public function testImportAsPhone()
    {
        /** @var DBmysql $DB */
        global $DB;
        PluginJamfMobileTestSync::import('Phone', 5, false);

        // Make sure the phone was created
        $iterator = $DB->request([
            'FROM'  => Phone::getTable(),
            'WHERE' => [
                'name' => 'Test iPad 3',
            ],
        ]);
        $this->assertEquals(1, $iterator->count());
        $item = $iterator->current();

        // Make sure the new phone is linked properly
        $link_iterator = $DB->request([
            'SELECT'    => ['glpi_plugin_jamf_devices.jamf_items_id'],
            'FROM'      => 'glpi_plugin_jamf_devices',
            'LEFT JOIN' => [
                PluginJamfMobileDevice::getTable() => [
                    'ON' => [
                        PluginJamfMobileDevice::getTable() => 'id',
                        'glpi_plugin_jamf_devices'         => 'jamf_items_id',
                    ],
                ],
            ],
            'WHERE' => [
                'itemtype' => 'Phone',
                'items_id' => $item['id'],
            ],
        ]);
        $this->assertEquals(1, $link_iterator->count());
        $link = $link_iterator->current();
        $this->assertEquals(5, $link['jamf_items_id']);

        $ext_iterator = $DB->request([
            'FROM'  => PluginJamfExtField::getTable(),
            'WHERE' => [
                'itemtype' => 'Phone',
                'items_id' => $item['id'],
                'name'     => 'uuid',
            ],
        ]);
        $this->assertEquals(1, $ext_iterator->count());
        $ext_field = $ext_iterator->current();
        $this->assertEquals('1aec6610a9401d2cc47cb55e1a2f7b500ab75864', $ext_field['value']);
    }

    public function testDiscoverSkipsAlreadyImportedDevices()
    {
        /** @var DBmysql $DB */
        global $DB;

        // Ensure the device is imported (may already be done by a previous test)
        PluginJamfMobileTestSync::import('Phone', 5, false);
        $this->assertGreaterThan(0, countElementsInTable('glpi_plugin_jamf_devices', [
            'jamf_type'     => 'MobileDevice',
            'jamf_items_id' => 5,
        ]));

        $DB->delete(PluginJamfImport::getTable(), ['jamf_type' => 'MobileDevice']);
        PluginJamfMobileTestSync::discover();

        // The imported device must not be queued again for import
        $this->assertEquals(0, countElementsInTable(PluginJamfImport::getTable(), [
            'jamf_type'     => 'MobileDevice',
            'jamf_items_id' => 5,
        ]));
        // The other devices are still discovered
        $this->assertEquals(5, countElementsInTable(PluginJamfImport::getTable(), [
            'jamf_type' => 'MobileDevice',
        ]));
    }

    public static function deviceSyncEnginesProvider()
    {
        $engines = PluginJamfSync::getDeviceSyncEngines();
        $result  = [];
        foreach ($engines as $device_class => $sync_class) {
            $result[] = [
                $device_class,
                $sync_class,
            ];
        }

        return $result;
    }

    #[DataProvider('deviceSyncEnginesProvider')]
    public function testGetDeviceSyncEngineItem($device_class, $sync_class)
    {
        $rdc = new ReflectionClass($device_class);
        $this->assertSame($rdc->getParentClass()->getName(), PluginJamfAbstractDevice::class);
        $rsc = new ReflectionClass($sync_class);
        $this->assertTrue($rsc->isSubclassOf(PluginJamfSync::class));
    }

    /**
     * Run syncSecurity() on the given Jamf security data and return the pending changes.
     */
    private function runSyncSecurity(array $security): array
    {
        $phone = new Phone();
        $phone->add(['name' => 'Security sync test', 'entities_id' => 0]);

        $sync = new PluginJamfMobileTestSync($phone, ['security' => $security]);
        $rc   = new ReflectionClass($sync);
        $rc->getMethod('syncSecurity')->invoke($sync);

        return [
            'status'    => $rc->getProperty('status')->getValue($sync)['syncSecurity'],
            'common'    => $rc->getProperty('commondevice_changes')->getValue($sync),
            'jamf_item' => $rc->getProperty('jamfplugin_item_changes')->getValue($sync),
        ];
    }

    public function testSyncSecurityIgnoresMissingKeys()
    {
        $result = $this->runSyncSecurity([]);

        $this->assertSame(PluginJamfSync::STATUS_OK, $result['status']);
        $this->assertSame([], $result['common']);
        $this->assertSame([], $result['jamf_item']);
    }

    public function testSyncSecurityIgnoresNullValues()
    {
        $result = $this->runSyncSecurity([
            'activation_lock_enabled' => null,
            'lost_mode_enabled'       => null,
            'lost_location_latitude'  => null,
        ]);

        $this->assertSame(PluginJamfSync::STATUS_OK, $result['status']);
        $this->assertSame([], $result['common']);
        $this->assertSame([], $result['jamf_item']);
    }

    public function testSyncSecurityWritesFalsyValues()
    {
        $result = $this->runSyncSecurity([
            'activation_lock_enabled' => false,
            'lost_mode_enabled'       => 'Disabled',
            'lost_mode_enforced'      => false,
            'lost_mode_message'       => '',
            'lost_mode_phone'         => '',
            'lost_location_latitude'  => '',
            'lost_location_longitude' => '',
            'lost_location_altitude'  => '0',
            'lost_location_speed'     => 0,
        ]);

        $this->assertSame(PluginJamfSync::STATUS_OK, $result['status']);
        $this->assertSame(['activation_lock_enabled' => false], $result['common']);
        $this->assertSame([
            'lost_mode_enabled'       => 'Disabled',
            'lost_mode_enforced'      => false,
            'lost_mode_message'       => '',
            'lost_mode_phone'         => '',
            'lost_location_latitude'  => '',
            'lost_location_longitude' => '',
            'lost_location_altitude'  => '0',
            'lost_location_speed'     => 0,
        ], $result['jamf_item']);
    }
}
