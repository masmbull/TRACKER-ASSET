<?php

namespace Database\Seeders;

use App\Models\AgentApiToken;
use App\Models\AgentTelemetry;
use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\AssetAudit;
use App\Models\AssetCategory;
use App\Models\AssetRepair;
use App\Models\AssetStatus;
use App\Models\AssetTransfer;
use App\Models\Company;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('DemoSeeder must not run in production.');
        }

        $this->command?->info('Seeding demo data...');

        $companies = $this->seedCompanies();
        $locations = $this->seedLocations();
        $categories = $this->seedCategories();
        $statuses = $this->seedStatuses();
        $users = $this->seedUsers();
        $assets = $this->seedAssets($companies, $locations, $categories, $statuses, $users);

        $this->seedAssignments($assets, $users, $locations);
        $this->seedRepairs($assets, $statuses);
        $this->seedAudits($assets, $users);
        $this->seedTransfers($assets, $users, $locations);
        $this->seedAgentDevices($assets, $users);

        $this->command?->info('Done! Demo data seeded successfully.');
    }

    // ─── Master data ────────────────────────────────────────────────

    private function seedCompanies(): array
    {
        $rows = [
            ['name' => 'PT. MAHAKARYA SUKSES INDONESIA', 'code' => 'MSI'],
            ['name' => 'PT. STEIN PERKASA INTERNASIONAL', 'code' => 'SPI'],
            ['name' => 'PT. MITRA ELEKTRO PERKASA',       'code' => 'MEP'],
            ['name' => 'PT. PERKASA INJEKSI INDONESIA',   'code' => 'PII'],
            ['name' => 'PT. SUKA DESSERT INDONESIA',      'code' => 'SDI'],
        ];
        $result = [];
        foreach ($rows as $r) {
            $result[$r['code']] = Company::firstOrCreate(['code' => $r['code']], ['name' => $r['name'], 'address' => '']);
        }

        return $result;
    }

    private function seedLocations(): array
    {
        $rows = [
            ['name' => 'Jakarta HQ',       'branch' => 'Main',      'type' => 'office'],
            ['name' => 'Bandung Office',    'branch' => 'West Java', 'type' => 'office'],
            ['name' => 'Surabaya Office',   'branch' => 'East Java', 'type' => 'office'],
            ['name' => 'Warehouse Jakarta', 'branch' => 'Main',      'type' => 'warehouse'],
            ['name' => 'Warehouse Bandung', 'branch' => 'West Java', 'type' => 'warehouse'],
            ['name' => 'Server Room HQ',    'branch' => 'Main',      'type' => 'office'],
        ];
        $result = [];
        foreach ($rows as $r) {
            $result[$r['name']] = Location::firstOrCreate(
                ['name' => $r['name']],
                array_merge($r, ['address' => '', 'status' => 'active'])
            );
        }

        return $result;
    }

    private function seedCategories(): array
    {
        $names = ['Laptop', 'PC', 'Server', 'Printer', 'Monitor', 'Network', 'CCTV', 'UPS', 'Storage', 'Phone', 'Projector', 'Other'];
        $result = [];
        foreach ($names as $n) {
            $result[$n] = AssetCategory::firstOrCreate(['name' => $n]);
        }

        return $result;
    }

    private function seedStatuses(): array
    {
        $names = ['Active', 'Available', 'Assigned', 'Repair', 'Retired', 'Disposed'];
        $result = [];
        foreach ($names as $n) {
            $result[$n] = AssetStatus::firstOrCreate(['name' => $n]);
        }

        return $result;
    }

    // ─── Users ──────────────────────────────────────────────────────

    private function seedUsers(): array
    {
        // Fictional identities only: these rows land in the database, so a
        // real staff email or name here would be committed people data.
        $rows = [
            ['name' => 'Sample User One',  'email' => 'sample.user.one@example.com',  'role' => 'admin',      'dept' => 'IT',         'title' => 'IT Manager'],
            ['name' => 'Sample User Two',  'email' => 'sample.user.two@example.com',  'role' => 'support',    'dept' => 'IT',         'title' => 'IT Support'],
            ['name' => 'Sample User Three', 'email' => 'sample.user.three@example.com', 'role' => 'technician', 'dept' => 'IT',         'title' => 'IT Technician'],
            ['name' => 'Sample User Four', 'email' => 'sample.user.four@example.com', 'role' => 'viewer',     'dept' => 'Finance',    'title' => 'Finance Manager'],
            ['name' => 'Sample User Five', 'email' => 'sample.user.five@example.com', 'role' => 'viewer',     'dept' => 'Operations', 'title' => 'Operations Staff'],
            ['name' => 'Sample User Six',  'email' => 'sample.user.six@example.com',  'role' => 'viewer',     'dept' => 'HR',         'title' => 'HR Manager'],
            ['name' => 'Sample User Seven', 'email' => 'sample.user.seven@example.com', 'role' => 'viewer',    'dept' => 'Marketing',  'title' => 'Marketing Staff'],
            ['name' => 'Sample User Eight', 'email' => 'sample.user.eight@example.com', 'role' => 'viewer',    'dept' => 'Accounting', 'title' => 'Accountant'],
            ['name' => 'Sample User Nine', 'email' => 'sample.user.nine@example.com', 'role' => 'viewer',     'dept' => 'Sales',      'title' => 'Sales Manager'],
            ['name' => 'Sample User Ten',  'email' => 'sample.user.ten@example.com',  'role' => 'support',    'dept' => 'IT',         'title' => 'IT Support'],
        ];
        $result = [];
        foreach ($rows as $r) {
            $result[$r['email']] = User::firstOrCreate(
                ['email' => $r['email']],
                [
                    'name' => $r['name'],
                    'password' => Hash::make($this->demoPassword()),
                    'role' => $r['role'],
                    'department' => $r['dept'],
                    'job_title' => $r['title'],
                    'is_active' => true,
                ]
            );
        }
        $this->command?->info('  Users: '.count($result));

        return $result;
    }

    /**
     * The shared demo password is a local convenience, not a committed secret.
     */
    private function demoPassword(): string
    {
        $password = config('demo.user_password');

        if (! is_string($password) || strlen($password) < 12) {
            throw new \RuntimeException(
                'Set SEED_DEMO_USER_PASSWORD (minimum 12 characters) before running DemoSeeder.'
            );
        }

        return $password;
    }

    // ─── Assets ─────────────────────────────────────────────────────

    private function seedAssets(array $co, array $loc, array $cat, array $st, array $users): array
    {
        $assets = [];
        $userArr = array_values($users);
        $coArr = array_values($co);
        $admin = $userArr[0];

        $vendors = ['PT. Datascrip', 'PT. Synnex Metrodata', 'PT. Multipolar Technology', 'iBox Indonesia'];
        $cpus = ['Intel Core i5-1335U', 'Intel Core i7-1265U', 'Intel Core i5-1235U', 'Intel Core i7-1355U', 'AMD Ryzen 5 7530U', 'Apple M2 Pro'];
        $rams = ['8GB', '16GB', '16GB', '32GB'];
        $nvmes = ['256GB NVMe SSD', '512GB NVMe SSD', '512GB NVMe SSD', '1TB NVMe SSD'];

        // ── Laptops ─────────────────────────────────────────────────
        $laptops = [
            ['brand' => 'Dell',   'model' => 'Latitude 5540',  'sn' => 'DL-5540-2024-001', 'hostname' => 'LAPTOP-DL-001', 'status' => 'Assigned', 'loc' => 'Jakarta HQ',       'year' => 2024, 'price' => 14500000],
            ['brand' => 'Dell',   'model' => 'Latitude 5540',  'sn' => 'DL-5540-2024-002', 'hostname' => 'LAPTOP-DL-002', 'status' => 'Assigned', 'loc' => 'Jakarta HQ',       'year' => 2024, 'price' => 14500000],
            ['brand' => 'Dell',   'model' => 'Latitude 5440',  'sn' => 'DL-5440-2023-003', 'hostname' => 'LAPTOP-DL-003', 'status' => 'Available', 'loc' => 'Warehouse Jakarta', 'year' => 2023, 'price' => 12000000],
            ['brand' => 'Lenovo', 'model' => 'ThinkPad E15',   'sn' => 'LN-E15-2023-004', 'hostname' => 'LAPTOP-LN-004', 'status' => 'Assigned', 'loc' => 'Bandung Office',   'year' => 2023, 'price' => 11500000],
            ['brand' => 'Lenovo', 'model' => 'ThinkPad L14',   'sn' => 'LN-L14-2024-005', 'hostname' => 'LAPTOP-LN-005', 'status' => 'Assigned', 'loc' => 'Bandung Office',   'year' => 2024, 'price' => 10800000],
            ['brand' => 'HP',     'model' => 'EliteBook 840',  'sn' => 'HP-840-2022-006',  'hostname' => 'LAPTOP-HP-006', 'status' => 'Repair',   'loc' => 'Jakarta HQ',       'year' => 2022, 'price' => 13000000],
            ['brand' => 'HP',     'model' => 'ProBook 450',    'sn' => 'HP-450-2023-007',  'hostname' => 'LAPTOP-HP-007', 'status' => 'Assigned', 'loc' => 'Surabaya Office',  'year' => 2023, 'price' => 9500000],
            ['brand' => 'Asus',   'model' => 'ExpertBook B2',  'sn' => 'AS-B2-2024-008',   'hostname' => 'LAPTOP-AS-008', 'status' => 'Available', 'loc' => 'Warehouse Jakarta', 'year' => 2024, 'price' => 11200000],
            ['brand' => 'Apple',  'model' => 'MacBook Pro M2', 'sn' => 'AP-M2-2023-009',   'hostname' => 'LAPTOP-AP-009', 'status' => 'Assigned', 'loc' => 'Jakarta HQ',       'year' => 2023, 'price' => 35000000],
            ['brand' => 'Dell',   'model' => 'Inspiron 15',    'sn' => 'DL-I15-2021-010',  'hostname' => 'LAPTOP-DL-010', 'status' => 'Retired',  'loc' => 'Warehouse Jakarta', 'year' => 2021, 'price' => 8000000],
            ['brand' => 'Lenovo', 'model' => 'IdeaPad 5',      'sn' => 'LN-IP5-2022-011',  'hostname' => 'LAPTOP-LN-011', 'status' => 'Assigned', 'loc' => 'Jakarta HQ',       'year' => 2022, 'price' => 9200000],
            ['brand' => 'HP',     'model' => 'Spectre x360',   'sn' => 'HP-X360-2024-012', 'hostname' => 'LAPTOP-HP-012', 'status' => 'Assigned', 'loc' => 'Jakarta HQ',       'year' => 2024, 'price' => 22000000],
        ];

        foreach ($laptops as $i => $l) {
            if (Asset::where('serial_number', $l['sn'])->exists()) {
                continue;
            }
            $asset = Asset::create([
                'company_id' => $coArr[$i % count($coArr)]->id,
                'category_id' => $cat['Laptop']->id,
                'asset_status_id' => $st[$l['status']]->id,
                'location_id' => $loc[$l['loc']]->id,
                'brand' => $l['brand'],
                'model' => $l['model'],
                'serial_number' => $l['sn'],
                'hostname' => $l['hostname'],
                'processor' => $cpus[$i % count($cpus)],
                'ram' => $rams[$i % count($rams)],
                'storage' => $nvmes[$i % count($nvmes)],
                'os_version' => $l['brand'] === 'Apple' ? 'macOS Ventura 13.6' : 'Windows 11 Pro',
                'purchase_year' => $l['year'],
                'purchase_price' => $l['price'],
                'useful_life_years' => 4,
                'vendor' => $vendors[$i % count($vendors)],
                'warranty_until' => now()->addYears(rand(0, 2))->toDateString(),
                'deploy_date' => now()->subMonths(rand(1, 36))->toDateString(),
                'mac_address' => $this->fakeMac(),
                'admin_it_pic' => $admin->id,
                'current_user_id' => $l['status'] === 'Assigned' ? $userArr[($i + 2) % count($userArr)]->id : null,
                'is_active' => ! in_array($l['status'], ['Retired', 'Disposed']),
            ]);
            $assets[] = $asset;
        }

        // ── Desktop PC ──────────────────────────────────────────────
        $pcs = [
            ['brand' => 'Dell',   'model' => 'OptiPlex 7010',    'sn' => 'PC-DL-2023-001', 'hostname' => 'PC-DL-001', 'status' => 'Active',   'loc' => 'Jakarta HQ'],
            ['brand' => 'HP',     'model' => 'EliteDesk 800',    'sn' => 'PC-HP-2022-002', 'hostname' => 'PC-HP-002', 'status' => 'Active',   'loc' => 'Jakarta HQ'],
            ['brand' => 'Lenovo', 'model' => 'ThinkCentre M90',  'sn' => 'PC-LN-2023-003', 'hostname' => 'PC-LN-003', 'status' => 'Available', 'loc' => 'Warehouse Jakarta'],
            ['brand' => 'Dell',   'model' => 'OptiPlex 5000',    'sn' => 'PC-DL-2021-004', 'hostname' => 'PC-DL-004', 'status' => 'Repair',   'loc' => 'Jakarta HQ'],
            ['brand' => 'Asus',   'model' => 'ProArt Station PA90', 'sn' => 'PC-AS-2024-005', 'hostname' => 'PC-AS-005', 'status' => 'Active', 'loc' => 'Jakarta HQ'],
        ];
        foreach ($pcs as $i => $pc) {
            if (Asset::where('serial_number', $pc['sn'])->exists()) {
                continue;
            }
            $asset = Asset::create([
                'company_id' => $coArr[$i % count($coArr)]->id,
                'category_id' => $cat['PC']->id,
                'asset_status_id' => $st[$pc['status']]->id,
                'location_id' => $loc[$pc['loc']]->id,
                'brand' => $pc['brand'],
                'model' => $pc['model'],
                'serial_number' => $pc['sn'],
                'hostname' => $pc['hostname'],
                'processor' => 'Intel Core i5-13500',
                'ram' => '16GB',
                'storage' => '512GB SSD',
                'os_version' => 'Windows 11 Pro',
                'purchase_year' => 2021 + ($i % 4),
                'purchase_price' => 7500000,
                'useful_life_years' => 5,
                'vendor' => $vendors[$i % count($vendors)],
                'is_active' => true,
            ]);
            $assets[] = $asset;
        }

        // ── Server ──────────────────────────────────────────────────
        $servers = [
            ['brand' => 'Dell',   'model' => 'PowerEdge R740',   'sn' => 'SRV-DL-2022-001', 'hostname' => 'SRV-APP-01', 'price' => 95000000],
            ['brand' => 'HP',     'model' => 'ProLiant DL380',   'sn' => 'SRV-HP-2021-002', 'hostname' => 'SRV-DB-01', 'price' => 88000000],
            ['brand' => 'Lenovo', 'model' => 'ThinkSystem SR630', 'sn' => 'SRV-LN-2023-003', 'hostname' => 'SRV-FILE-01', 'price' => 102000000],
        ];
        foreach ($servers as $i => $srv) {
            if (Asset::where('serial_number', $srv['sn'])->exists()) {
                continue;
            }
            $asset = Asset::create([
                'company_id' => $coArr[0]->id,
                'category_id' => $cat['Server']->id,
                'asset_status_id' => $st['Active']->id,
                'location_id' => $loc['Server Room HQ']->id,
                'brand' => $srv['brand'],
                'model' => $srv['model'],
                'serial_number' => $srv['sn'],
                'hostname' => $srv['hostname'],
                'processor' => 'Intel Xeon Silver 4316',
                'ram' => '64GB ECC',
                'storage' => '4TB RAID SAS',
                'os_version' => 'Windows Server 2022',
                'purchase_year' => 2021 + $i,
                'purchase_price' => $srv['price'],
                'useful_life_years' => 5,
                'vendor' => 'PT. Multipolar Technology',
                'is_active' => true,
            ]);
            $assets[] = $asset;
        }

        // ── Printer ─────────────────────────────────────────────────
        $printers = [
            ['brand' => 'Canon', 'model' => 'imageRUNNER 2206',  'sn' => 'PRT-CN-2022-001', 'hostname' => 'PRT-CN-001', 'loc' => 'Jakarta HQ'],
            ['brand' => 'Epson', 'model' => 'EcoTank L5290',     'sn' => 'PRT-EP-2023-002', 'hostname' => 'PRT-EP-002', 'loc' => 'Bandung Office'],
            ['brand' => 'HP',    'model' => 'LaserJet Pro 4001', 'sn' => 'PRT-HP-2023-003', 'hostname' => 'PRT-HP-003', 'loc' => 'Surabaya Office'],
        ];
        foreach ($printers as $i => $prt) {
            if (Asset::where('serial_number', $prt['sn'])->exists()) {
                continue;
            }
            $asset = Asset::create([
                'company_id' => $coArr[$i % count($coArr)]->id,
                'category_id' => $cat['Printer']->id,
                'asset_status_id' => $st['Active']->id,
                'location_id' => $loc[$prt['loc']]->id,
                'brand' => $prt['brand'],
                'model' => $prt['model'],
                'serial_number' => $prt['sn'],
                'hostname' => $prt['hostname'],
                'purchase_year' => 2022 + ($i % 2),
                'purchase_price' => 4500000,
                'useful_life_years' => 5,
                'vendor' => 'PT. Datascrip',
                'is_active' => true,
            ]);
            $assets[] = $asset;
        }

        // ── Network ─────────────────────────────────────────────────
        $networks = [
            ['brand' => 'Cisco',    'model' => 'Catalyst 2960-X', 'sn' => 'NET-CS-2021-001', 'hostname' => 'NET-SW-001'],
            ['brand' => 'Mikrotik', 'model' => 'RB4011',          'sn' => 'NET-MT-2022-002', 'hostname' => 'NET-RT-002'],
            ['brand' => 'Ubiquiti', 'model' => 'UniFi Switch 24', 'sn' => 'NET-UB-2023-003', 'hostname' => 'NET-SW-003'],
        ];
        foreach ($networks as $i => $net) {
            if (Asset::where('serial_number', $net['sn'])->exists()) {
                continue;
            }
            $asset = Asset::create([
                'company_id' => $coArr[0]->id,
                'category_id' => $cat['Network']->id,
                'asset_status_id' => $st['Active']->id,
                'location_id' => $loc['Server Room HQ']->id,
                'brand' => $net['brand'],
                'model' => $net['model'],
                'serial_number' => $net['sn'],
                'hostname' => $net['hostname'],
                'purchase_year' => 2021 + $i,
                'purchase_price' => 12000000,
                'useful_life_years' => 7,
                'vendor' => 'PT. Synnex Metrodata',
                'is_active' => true,
            ]);
            $assets[] = $asset;
        }

        // ── Monitor ─────────────────────────────────────────────────
        $monitors = [
            ['brand' => 'LG',      'model' => '27UK850-W 4K',   'sn' => 'MON-LG-2023-001', 'hostname' => 'MON-LG-001'],
            ['brand' => 'Samsung', 'model' => 'S27A800NM',      'sn' => 'MON-SS-2023-002', 'hostname' => 'MON-SS-002'],
            ['brand' => 'Dell',    'model' => 'UltraSharp U27', 'sn' => 'MON-DL-2022-003', 'hostname' => 'MON-DL-003'],
        ];
        foreach ($monitors as $i => $mon) {
            if (Asset::where('serial_number', $mon['sn'])->exists()) {
                continue;
            }
            $asset = Asset::create([
                'company_id' => $coArr[$i % count($coArr)]->id,
                'category_id' => $cat['Monitor']->id,
                'asset_status_id' => $st['Active']->id,
                'location_id' => $loc['Jakarta HQ']->id,
                'brand' => $mon['brand'],
                'model' => $mon['model'],
                'serial_number' => $mon['sn'],
                'hostname' => $mon['hostname'],
                'purchase_year' => 2022 + ($i % 2),
                'purchase_price' => 5500000,
                'useful_life_years' => 6,
                'vendor' => 'PT. Datascrip',
                'is_active' => true,
            ]);
            $assets[] = $asset;
        }

        $this->command?->info('  Assets: '.count($assets));

        return $assets;
    }

    // ─── Assignments ────────────────────────────────────────────────

    private function seedAssignments(array $assets, array $users, array $locations): void
    {
        $userArr = array_values($users);
        $count = 0;
        $assignedId = AssetStatus::where('name', 'Assigned')->first()?->id;

        foreach ($assets as $i => $asset) {
            if ($asset->asset_status_id !== $assignedId) {
                continue;
            }
            if (AssetAssignment::where('asset_id', $asset->id)->where('returned_date', null)->exists()) {
                continue;
            }

            AssetAssignment::create([
                'asset_id' => $asset->id,
                'user_id' => $asset->current_user_id ?? $userArr[$i % count($userArr)]->id,
                'assigned_date' => now()->subMonths(rand(1, 24))->toDateString(),
                'returned_date' => null,
                'to_location_id' => $asset->location_id,
                'notes' => 'Assigned for daily operational use.',
            ]);
            $count++;
        }
        $this->command?->info("  Assignments: {$count}");
    }

    // ─── Repairs ────────────────────────────────────────────────────

    private function seedRepairs(array $assets, array $statuses): void
    {
        $repairId = $statuses['Repair']->id;
        $problems = ['LCD tidak menyala', 'Keyboard rusak', 'Baterai tidak bisa charge', 'Hardisk bad sector', 'Fan bunyi keras'];
        $vendors = ['PT. Datascrip Service', 'PT. HP Indonesia Service', 'PT. Dell Indonesia'];

        foreach ($assets as $a) {
            if ($a->asset_status_id !== $repairId) {
                continue;
            }
            if (AssetRepair::where('asset_id', $a->id)->exists()) {
                continue;
            }
            AssetRepair::create([
                'asset_id' => $a->id,
                'date' => now()->subDays(rand(5, 30))->toDateString(),
                'problem' => $problems[rand(0, count($problems) - 1)],
                'action' => 'Dikirim ke vendor untuk perbaikan',
                'vendor' => $vendors[rand(0, count($vendors) - 1)],
                'cost' => [500000, 750000, 1200000, 2000000][rand(0, 3)],
                'status' => 'in_progress',
                'notes' => 'Estimasi selesai 7-14 hari kerja.',
            ]);
        }

        // Tambah 1 repair history yang selesai
        $first = $assets[0] ?? null;
        if ($first && ! AssetRepair::where('asset_id', $first->id)->where('status', 'completed')->exists()) {
            AssetRepair::create([
                'asset_id' => $first->id,
                'date' => now()->subMonths(6)->toDateString(),
                'problem' => 'Overheat dan fan bunyi keras',
                'action' => 'Penggantian thermal paste dan kipas',
                'vendor' => 'PT. Datascrip Service',
                'cost' => 350000,
                'status' => 'completed',
                'notes' => 'Selesai dalam 3 hari kerja.',
            ]);
        }
        $this->command?->info('  Repairs: seeded.');
    }

    // ─── Audits ─────────────────────────────────────────────────────

    private function seedAudits(array $assets, array $users): void
    {
        $userArr = array_values($users);
        $count = 0;

        foreach (array_slice($assets, 0, 12) as $i => $asset) {
            if (AssetAudit::where('asset_id', $asset->id)->exists()) {
                continue;
            }
            $result = $i % 5 === 0 ? 'MISMATCH' : 'MATCH';
            AssetAudit::create([
                'asset_id' => $asset->id,
                'auditor_id' => $userArr[$i % count($userArr)]->id,
                'audit_date' => now()->subDays(rand(10, 90))->toDateString(),
                'result' => $result,
                'notes' => $result === 'MATCH'
                    ? 'Semua data sesuai dengan registrasi.'
                    : 'Perbedaan pada spesifikasi RAM. Register: 8GB, Aktual: 16GB.',
            ]);
            $count++;
        }
        $this->command?->info("  Audits: {$count}");
    }

    // ─── Transfers ──────────────────────────────────────────────────

    private function seedTransfers(array $assets, array $users, array $locations): void
    {
        $userArr = array_values($users);
        $locArr = array_values($locations);
        $count = 0;

        foreach (array_slice($assets, 0, 8) as $i => $asset) {
            if (AssetTransfer::where('asset_id', $asset->id)->exists()) {
                continue;
            }
            AssetTransfer::create([
                'asset_id' => $asset->id,
                'company_id' => $asset->company_id,
                'transfer_number' => 'TRF-'.now()->format('Y').'-'.str_pad($i + 1, 4, '0', STR_PAD_LEFT),
                'transfer_date' => now()->subDays(rand(30, 180))->toDateString(),
                'from_user_id' => $userArr[($i + 1) % count($userArr)]->id,
                'to_user_id' => $userArr[($i + 2) % count($userArr)]->id,
                'from_location_id' => $locArr[$i % count($locArr)]->id,
                'to_location_id' => $locArr[($i + 1) % count($locArr)]->id,
                'submitted_by' => $userArr[0]->id,
                'status' => $i % 3 === 0 ? 'pending' : 'approved',
                'notes' => 'Mutasi perangkat antar departemen.',
            ]);
            $count++;
        }
        $this->command?->info("  Transfers: {$count}");
    }

    // ─── Agent Devices (Live Fleet) ──────────────────────────────────

    private function seedAgentDevices(array $assets, array $users): void
    {
        $userArr = array_values($users);
        $admin = $userArr[0];

        // Ambil laptop & PC yang Assigned/Active untuk dijadikan device fleet
        $fleetAssets = collect($assets)->filter(function ($a) {
            $catName = $a->category?->name ?? AssetCategory::find($a->category_id)?->name;
            $status = AssetStatus::find($a->asset_status_id)?->name;

            return in_array($catName, ['Laptop', 'PC']) && in_array($status, ['Assigned', 'Active', 'Available']);
        })->take(8)->values();

        $deviceDefs = [
            ['name' => 'LAPTOP-DL-001', 'user' => 'sample.user.one',   'ip' => '192.168.1.101', 'bat' => 85,  'disk' => 72, 'online' => true,  'elevated' => true],
            ['name' => 'LAPTOP-LN-004', 'user' => 'sample.user.four',  'ip' => '192.168.1.102', 'bat' => 42,  'disk' => 45, 'online' => true,  'elevated' => false],
            ['name' => 'LAPTOP-HP-007', 'user' => 'sample.user.five',  'ip' => '192.168.1.103', 'bat' => 15,  'disk' => 88, 'online' => true,  'elevated' => false],
            ['name' => 'LAPTOP-AP-009', 'user' => 'sample.user.nine',  'ip' => '192.168.1.104', 'bat' => 97,  'disk' => 32, 'online' => true,  'elevated' => true],
            ['name' => 'LAPTOP-LN-005', 'user' => 'sample.user.six',   'ip' => '192.168.1.105', 'bat' => 63,  'disk' => 55, 'online' => false, 'elevated' => false],
            ['name' => 'LAPTOP-HP-012', 'user' => 'sample.user.seven', 'ip' => '192.168.1.106', 'bat' => 78,  'disk' => 20, 'online' => true,  'elevated' => false],
            ['name' => 'PC-DL-001',     'user' => 'sample.user.two',   'ip' => '192.168.1.111', 'bat' => null, 'disk' => 60, 'online' => true,  'elevated' => true],
            ['name' => 'PC-HP-002',     'user' => 'sample.user.three', 'ip' => '192.168.1.112', 'bat' => null, 'disk' => 38, 'online' => false, 'elevated' => true],
        ];

        $count = 0;
        foreach ($fleetAssets as $i => $asset) {
            $def = $deviceDefs[$i] ?? null;
            if (! $def) {
                continue;
            }

            $deviceId = 'DEV-'.strtoupper(Str::random(8));
            $tokenVal = Str::random(60);

            // Skip if already seeded
            if (AgentApiToken::where('name', $def['name'])->exists()) {
                continue;
            }

            $token = AgentApiToken::create([
                'name' => $def['name'],
                'token_hash' => hash('sha256', $tokenVal),
                'token_plain' => $tokenVal,
                'abilities' => ['audit'],
                'is_active' => true,
                'expires_at' => now()->addYears(2),
                'device_id' => $deviceId,
                'platform' => in_array($asset->brand ?? '', ['Apple']) ? 'macos' : 'windows',
                'agent_version' => '1.4.2',
                'last_used_at' => $def['online'] ? now()->subMinutes(rand(1, 8)) : now()->subHours(rand(2, 48)),
                'last_seen_at' => $def['online'] ? now()->subMinutes(rand(1, 8)) : now()->subHours(rand(2, 48)),
                'mac_address' => $this->fakeMac(),
            ]);

            // Telemetry
            AgentTelemetry::create([
                'agent_token_id' => $token->id,
                'asset_id' => $asset->id,
                'device_id' => $deviceId,
                'hostname' => $def['name'],
                'logged_in_user' => $def['user'],
                'os' => $asset->brand === 'Apple' ? 'macOS Ventura 13.6' : 'Windows 11 Pro',
                'ip_address' => $def['ip'],
                'is_elevated' => $def['elevated'],
                'battery_percent' => $def['bat'],
                'battery_health' => $def['bat'] ? rand(85, 98) : null,
                'battery_cycle_count' => $def['bat'] ? rand(50, 400) : null,
                'battery_status' => $def['bat'] ? ($def['bat'] < 20 ? 'low' : 'normal') : null,
                'disk_free_gb' => round(512 * (1 - $def['disk'] / 100), 1),
                'disk_total_gb' => 512,
                'disk_free_percent' => 100 - $def['disk'],
                'ram_config' => '2x8GB DDR4-3200',
                'uptime_hours' => $def['online'] ? round(rand(1, 72) + rand(0, 59) / 60, 2) : 0,
                'reported_at' => $def['online'] ? now()->subMinutes(rand(1, 8)) : now()->subHours(rand(2, 48)),
            ]);

            $count++;
        }

        $this->command?->info("  Agent devices: {$count}");
    }

    // ─── Helpers ────────────────────────────────────────────────────

    private function fakeMac(): string
    {
        return implode(':', array_map(fn () => strtoupper(dechex(rand(0, 255))), range(1, 6)));
    }
}
