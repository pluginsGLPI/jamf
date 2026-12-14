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
use PluginJamfAbstractDevice;
use PluginJamfComputer;

class PluginJamfAbstractDeviceTest extends AbstractDBTest
{
    public function testPurgeClearsJamfItemClassCache(): void
    {
        /** @var DBmysql $DB */
        global $DB;

        $computer = $this->createItem(Computer::class, ['name' => __FUNCTION__, 'entities_id' => 0]);
        $DB->insert('glpi_plugin_jamf_devices', [
            'jamf_type' => 'Computer',
            'itemtype'  => Computer::class,
            'items_id'  => $computer->getID(),
            'udid'      => __FUNCTION__,
        ]);
        $DB->insert(PluginJamfComputer::getTable(), ['glpi_plugin_jamf_devices_id' => $DB->insertId()]);

        $this->assertSame(PluginJamfComputer::class, PluginJamfAbstractDevice::getJamfItemClassForGLPIItem(Computer::class, $computer->getID()));

        $this->assertTrue($computer->delete(['id' => $computer->getID()], true));

        $this->assertNull(PluginJamfAbstractDevice::getJamfItemClassForGLPIItem(Computer::class, $computer->getID()));
    }
}
