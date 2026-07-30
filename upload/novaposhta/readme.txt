=== Nova Poshta for WooCommerce ===
Contributors: local
Requires at least: 6.5
Requires PHP: 7.4
WC requires at least: 8.0
Stable tag: 1.1.1
License: GPLv2 or later

Nova Poshta delivery with synchronized cities and departments.

== Installation ==

1. Activate the plugin.
2. Open WooCommerce > Nova Poshta, save the API key, and synchronize the directories.
3. Open WooCommerce > Settings > Shipping > Shipping zones and add Nova Poshta to a zone.

The plugin refreshes the directories daily through WP-Cron. Deactivation stops the cron task but preserves settings and data. Deleting the plugin through WordPress runs uninstall.php and removes both custom tables and plugin options.
