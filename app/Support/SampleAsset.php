<?php

namespace App\Support;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetStatus;
use App\Models\Company;
use App\Models\Location;
use App\Models\User;

/**
 * The sample asset the template preview routes render with.
 *
 * A plain model, not a factory make(): factories can create lookup rows, and an
 * unauthenticated preview 500'd on a fresh database because of it.
 *
 * This used to be a function declared in routes/web.php. Under `artisan
 * optimize` the routes are served from the route cache, so that file is never
 * evaluated and the function did not exist at runtime - the preview page
 * answered 500 in production while working on any machine with uncached
 * routes. A class is autoloaded and has no such dependency on how routes are
 * loaded.
 */
class SampleAsset
{
    public static function make(): Asset
    {
        $asset = new Asset([
            'asset_id' => 'LAPTOP-0001',
            'brand' => 'Lenovo',
            'model' => 'ThinkPad X1 Carbon Gen 11',
            'serial_number' => 'PF123456',
            'hostname' => 'LAPTOP-0001',
            'processor' => 'Intel Core i7-1365U',
            'ram' => '16 GB',
            'storage' => '512 GB SSD',
            'os_version' => 'Windows 11 Pro 23H2',
        ]);

        $asset->setRelation('company', new Company(['name' => 'PT. MAHAKARYA SUKSES INDONESIA']));
        $asset->setRelation('category', new AssetCategory(['name' => 'Laptop']));
        $asset->setRelation('status', new AssetStatus(['name' => 'Active']));
        $asset->setRelation('location', new Location(['name' => 'Head Office']));
        $asset->setRelation('currentUser', new User([
            'name' => 'Budi Santoso', 'employee_id' => 'EMP001',
            'department' => 'IT Support', 'email' => 'budi@mito.co.id',
        ]));
        $asset->setRelation('adminItPic', new User([
            'name' => 'Ahmad IT', 'employee_id' => 'IT001',
            'department' => 'IT Infrastructure', 'email' => 'ahmad@mito.co.id',
        ]));

        return $asset;
    }
}
