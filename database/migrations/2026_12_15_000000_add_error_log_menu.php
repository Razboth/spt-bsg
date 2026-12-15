<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Menu "Log Error", diletakkan di sebelah "Log Aktifitas" dengan role yang sama.
 */
return new class extends Migration
{
    private const PERMISSION = 'view settings/error-logs';

    public function up()
    {
        $sibling = DB::table('app_menus')->where('target', 'log-activities')->first();
        if (!$sibling || DB::table('app_permissions')->where('name', self::PERMISSION)->exists()) {
            return;
        }

        DB::transaction(function () use ($sibling) {
            $menuId = DB::table('app_menus')->insertGetId([
                'parent_id' => $sibling->parent_id,
                'app_modul_id' => $sibling->app_modul_id,
                'app_sub_modul_id' => $sibling->app_sub_modul_id,
                'name' => 'Log Error',
                'target' => 'error-logs',
                'icon' => 'fa-solid fa-bug',
                'order' => $sibling->order + 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $permissionId = DB::table('app_permissions')->insertGetId([
                'type' => 'menu',
                'type_id' => $menuId,
                'method' => 'view',
                'name' => self::PERMISSION,
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $roleIds = DB::table('app_role_has_permissions as rp')
                ->join('app_permissions as p', 'p.id', '=', 'rp.permission_id')
                ->where('p.name', 'view settings/log-activities')
                ->pluck('rp.role_id');

            DB::table('app_role_has_permissions')->insert(
                $roleIds->map(fn ($roleId) => ['permission_id' => $permissionId, 'role_id' => $roleId])->all()
            );
        });

        Cache::forget('app_menus'); // daftar menu di-cache forever di AppServiceProvider
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        $permission = DB::table('app_permissions')->where('name', self::PERMISSION)->first();
        if (!$permission) {
            return;
        }

        DB::table('app_role_has_permissions')->where('permission_id', $permission->id)->delete();
        DB::table('app_permissions')->where('id', $permission->id)->delete();
        DB::table('app_menus')->where('id', $permission->type_id)->delete();

        Cache::forget('app_menus'); // daftar menu di-cache forever di AppServiceProvider
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
