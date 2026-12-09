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

/**
 * Abstraction for all Jamf device types (Mobile device and Computer for now)
 * @since 2.0.0
 */
abstract class PluginJamfAbstractDevice extends CommonDBChild
{
    public static string $itemtype       = 'itemtype';

    public static string $items_id       = 'items_id';

    public static $jamftype_name;

    public static bool $mustBeAttached = false;

    /**
     * Display the extra information for Jamf devices on the main Computer or Phone tab.
     * @return void|bool Displays HTML only if a supported item is in the params parameter. If there is any issue, false is returned.
     * @since 1.0.0
     * @since 2.0.0 Renamed from showForComputerOrPhoneMain to showForItem
     */
    abstract public static function showForItem(array $params);

    /**
     * Get a direct link to the device on the Jamf server.
     * @param int $jamf_id The Jamf ID of the device.
     * @return string Jamf URL for the mobile device.
     */
    abstract public static function getJamfDeviceUrl(int $jamf_id): string;

    /**
     * Cleanup relations when an item is purged.
     * @global DBmysql $DB
     */
    private static function purgeItemCommon(CommonDBTM $item)
    {
        /** @var DBmysql $DB */
        global $DB;

        $jamf_class = static::getJamfItemClassForGLPIItem($item::class, $item->getID());
        if (!is_string($jamf_class)) {
            return;
        }

        $jamf_item = $jamf_class::getJamfItemForGLPIItem($item);
        if ($jamf_item === null) {
            return;
        }

        $device = $jamf_item->getJamfDeviceData();
        if (!empty($device)) {
            $DB->delete('glpi_plugin_jamf_devices', [
                'id' => $device['id'],
            ]);
            $DB->delete($jamf_item::getTable(), [
                'glpi_plugin_jamf_devices_id' => $device['id'],
            ]);
        }

        unset(self::$jamf_item_class_cache[$item::getType() . ':' . $item->getID()]);
    }

    /**
     * Cleanup relations when a Computer is purged.
     * @global DBmysql $DB
     */
    public static function plugin_jamf_purgeComputer(Computer $item)
    {
        self::purgeItemCommon($item);
    }

    /**
     * Cleanup relations when a Phone is purged.
     * @global DBmysql $DB
     */
    public static function plugin_jamf_purgePhone(Phone $item)
    {
        /** @var DBmysql $DB */
        global $DB;

        self::purgeItemCommon($item);
        $DB->delete(Item_OperatingSystem::getTable(), [
            'itemtype' => $item::class,
            'items_id' => $item->getID(),
        ]);
    }

    public static function preUpdatePhone($item)
    {
        if (isset($item->input['_plugin_jamf_uuid'])) {
            PluginJamfExtField::setValue($item::getType(), $item->getID(), 'uuid', $item->input['_plugin_jamf_uuid']);
        }
    }

    /**
     * Jamf class of each GLPI item already looked up in this request: forms ask for it once per tab and once for the main block.
     * @var array<string, ?string>
     */
    private static array $jamf_item_class_cache = [];

    public static function getJamfItemClassForGLPIItem(string $itemtype, $items_id): ?string
    {
        /** @var DBmysql $DB */
        global $DB;

        $cache_key = $itemtype . ':' . $items_id;
        if (array_key_exists($cache_key, self::$jamf_item_class_cache)) {
            return self::$jamf_item_class_cache[$cache_key];
        }

        $jamf_class = null;
        $iterator   = $DB->request([
            'SELECT' => [
                'jamf_type',
            ],
            'FROM'  => 'glpi_plugin_jamf_devices',
            'WHERE' => [
                'itemtype' => $itemtype,
                'items_id' => $items_id,
            ],
        ]);
        if (count($iterator) > 0) {
            $jamf_class = match ($iterator->current()['jamf_type']) {
                'Computer'     => PluginJamfComputer::class,
                'MobileDevice' => PluginJamfMobileDevice::class,
                default        => null,
            };
        }

        return self::$jamf_item_class_cache[$cache_key] = $jamf_class;
    }

    public static function getJamfItemForGLPIItem(CommonDBTM $item, $limit_to_type = false): ?PluginJamfAbstractDevice
    {
        /** @var DBmysql $DB */
        global $DB;

        $found_type = static::class;
        $found_id   = null;

        if (!$limit_to_type) {
            $iterator = $DB->request([
                'SELECT' => [
                    'jamf_type',
                    static::getTable() . '.id',
                    'itemtype',
                    'items_id',
                    'glpi_plugin_jamf_devices.jamf_items_id',
                ],
                'FROM'      => 'glpi_plugin_jamf_devices',
                'LEFT JOIN' => [
                    static::getTable() => [
                        'ON' => [
                            static::getTable()         => 'glpi_plugin_jamf_devices_id',
                            'glpi_plugin_jamf_devices' => 'id',
                        ],
                    ],
                ],
                'WHERE' => [
                    'itemtype' => $item::class,
                    'items_id' => $item->getID(),
                ],
            ]);
            if (count($iterator) > 0) {
                $jamf_data = $iterator->current();
                if ($jamf_data['jamf_type'] === 'Computer') {
                    $found_type = PluginJamfComputer::class;
                    $found_id   = $jamf_data['id'];
                } elseif ($jamf_data['jamf_type'] === 'MobileDevice') {
                    $found_type = PluginJamfMobileDevice::class;
                    $found_id   = $jamf_data['id'];
                }
            }
        }

        if ($found_id !== null) {
            $device = new $found_type();
            $device->getFromDB($found_id);

            return $device;
        }

        return null;
    }

    public function getGLPIItem()
    {
        $itemtype = $this->fields['itemtype'];

        if (!is_a($itemtype, CommonDBTM::class, true)) {
            throw new RuntimeException('Invalid itemtype stored in PluginJamfAbstractDevice: ' . $itemtype);
        }

        $item     = new $itemtype();
        $item->getFromDB($this->fields['items_id']);

        return $item;
    }

    public function getJamfDeviceData()
    {
        /** @var DBmysql $DB */
        global $DB;

        $iterator = $DB->request([
            'FROM'  => 'glpi_plugin_jamf_devices',
            'WHERE' => ['id' => $this->fields['glpi_plugin_jamf_devices_id']],
        ]);
        if (count($iterator) > 0) {
            return $iterator->current();
        }

        return [];
    }

    abstract public function getMDMCommands();

    public function getExtensionAttributes()
    {
        /** @var DBmysql $DB */
        global $DB;

        $ext_table      = PluginJamfExtensionAttribute::getTable();
        $item_ext_table = PluginJamfItem_ExtensionAttribute::getTable();

        $iterator = $DB->request([
            'SELECT' => [
                'name', 'data_type', 'value',
            ],
            'FROM'      => $ext_table,
            'LEFT JOIN' => [
                $item_ext_table => [
                    'FKEY' => [
                        $ext_table      => 'id',
                        $item_ext_table => 'glpi_plugin_jamf_extensionattributes_id',
                    ],
                ],
            ],
            'WHERE' => [
                $item_ext_table . '.itemtype' => static::class,
                'items_id'                    => $this->getID(),
            ],
        ]);

        $attributes = [];
        foreach ($iterator as $data) {
            $attributes[] = $data;
        }

        return $attributes;
    }
}
