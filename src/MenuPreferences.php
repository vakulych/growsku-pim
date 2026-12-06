<?php
declare(strict_types=1);
namespace App;
final class MenuPreferences
{
    public const ITEMS = ['/dashboard'=>'Dashboard nav','/catalog'=>'Catalog','/team-work'=>'Team workflow','/suppliers'=>'Suppliers','/pricing'=>'Pricing nav','/margin'=>'Margin nav','/inventory'=>'Inventory nav','/export'=>'Export','/sync-logs'=>'Sync logs nav','/excel'=>'Excel nav','/mappings'=>'Mappings nav','/duplicates'=>'Duplicates nav','/drafts'=>'Drafts nav','/webhooks'=>'Webhooks nav','/api-export'=>'Api export nav','/features'=>'Features nav','/quality'=>'Quality nav','/settings/currency'=>'Settings','/users'=>'Users','/audit'=>'Audit nav','/backups'=>'Backups nav'];
    public static function items(): array {
        return Auth::isAdmin() ? self::ITEMS : array_diff_key(self::ITEMS, array_flip(['/users','/audit','/backups','/webhooks','/drafts']));
    }
    public static function get(): ?array {
        $row = DB::fetch('SELECT value FROM app_settings WHERE name=:n', ['n'=>'menu_user_'.(int)Auth::user()['id']]);
        $v = $row ? json_decode($row['value'], true) : null;
        if (!is_array($v)) return null;
        $paths = array_values(array_intersect($v, array_keys(self::items())));
        // Surface newly added inventory controls in menus users customized earlier.
        if (in_array('/inventory', array_keys(self::items()), true) && !in_array('/inventory', $paths, true)) $paths[] = '/inventory';
        if (in_array('/team-work', array_keys(self::items()), true) && !in_array('/team-work', $paths, true)) $paths[] = '/team-work';
        return $paths;
    }
    public static function save(array $paths): void {
        $paths = array_values(array_unique(array_intersect($paths, array_keys(self::items()))));
        DB::q('INSERT INTO app_settings (name,value) VALUES (:n,:v) ON DUPLICATE KEY UPDATE value=VALUES(value)', ['n'=>'menu_user_'.(int)Auth::user()['id'], 'v'=>json_encode($paths)]);
    }
}
