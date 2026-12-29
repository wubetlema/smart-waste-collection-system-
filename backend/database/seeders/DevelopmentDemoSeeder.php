<?php

namespace Database\Seeders;

use App\Models\CollectionRoute;
use App\Models\Report;
use App\Models\User;
use App\Models\WasteBin;
use App\Models\Zone;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DevelopmentDemoSeeder extends Seeder
{
    public function run(): void
    {
        if ($this->app->environment('production')) {
            throw new RuntimeException('Demo accounts and data must never be seeded on a public server.');
        }

        // Development-only sample data. Never deploy these demo credentials publicly.
        $zones = [
            ['name' => 'Zone 1 – Kebele 01', 'code' => 'ZONE-01', 'kebele' => 'Kebele 01'],
            ['name' => 'Zone 2 – Kebele 02', 'code' => 'ZONE-02', 'kebele' => 'Kebele 02'],
            ['name' => 'Zone 3 – Kebele 03', 'code' => 'ZONE-03', 'kebele' => 'Kebele 03'],
            ['name' => 'Zone 4 – Kebele 04', 'code' => 'ZONE-04', 'kebele' => 'Kebele 04'],
            ['name' => 'Zone 5 – Kebele 05', 'code' => 'ZONE-05', 'kebele' => 'Kebele 05'],
            ['name' => 'Zone 10 – Industrial', 'code' => 'ZONE-10', 'kebele' => 'Industrial'],
            ['name' => 'Zone 11 – Market District', 'code' => 'ZONE-11', 'kebele' => 'Market'],
            ['name' => 'Zone 12 – University Area', 'code' => 'ZONE-12', 'kebele' => 'University'],
        ];
        foreach ($zones as $z) {
            Zone::create($z);
        }
        $zoneIds = Zone::pluck('id', 'code');

        // ===== USERS =====
        $admin = User::create([
            'first_name' => 'System',
            'last_name' => 'Admin',
            'email' => 'admin@smartwaste.et',
            'phone' => '+251911000001',
            'role' => 'admin',
            'zone_id' => null,
            'password' => Hash::make('admin123'),
            'status' => 'active',
        ]);

        $collectors = [
            ['first_name' => 'Dawit',  'last_name' => 'Hailu',    'email' => 'dawit@smartwaste.et',  'zone_id' => $zoneIds['ZONE-01']],
            ['first_name' => 'Selam',  'last_name' => 'Tesfaye',  'email' => 'selam@smartwaste.et',  'zone_id' => $zoneIds['ZONE-02']],
            ['first_name' => 'Yonas',  'last_name' => 'Bekele',   'email' => 'yonas@smartwaste.et',  'zone_id' => $zoneIds['ZONE-03']],
            ['first_name' => 'Tigist', 'last_name' => 'Alemu',    'email' => 'tigist@smartwaste.et', 'zone_id' => $zoneIds['ZONE-04']],
        ];
        foreach ($collectors as $c) {
            User::create(array_merge($c, [
                'role' => 'collector',
                'password' => Hash::make('collector123'),
                'status' => 'active',
            ]));
        }

        $citizens = [
            ['first_name' => 'Mulugeta', 'last_name' => 'Assefa',  'email' => 'mulugeta@email.com', 'zone_id' => $zoneIds['ZONE-02']],
            ['first_name' => 'Sara',     'last_name' => 'Kebede',  'email' => 'sara@email.com',     'zone_id' => $zoneIds['ZONE-03']],
            ['first_name' => 'Yared',    'last_name' => 'Tadesse', 'email' => 'yared@email.com',    'zone_id' => $zoneIds['ZONE-01']],
            ['first_name' => 'Bereket',  'last_name' => 'Tsegay',  'email' => 'bereket@email.com', 'zone_id' => $zoneIds['ZONE-04']],
        ];
        foreach ($citizens as $c) {
            User::create(array_merge($c, [
                'role' => 'citizen',
                'password' => Hash::make('citizen123'),
                'status' => 'active',
            ]));
        }

        // ===== WASTE BINS =====
        // Demo bins intentionally have no coordinates. Administrators must
        // enter verified coordinates before a bin appears on the maps.
        $binData = [
            ['zone_code' => 'ZONE-01', 'loc' => 'Adbar Hospital Road', 'type' => 'general', 'fill' => 92],
            ['zone_code' => 'ZONE-02', 'loc' => 'Kombolcha Market', 'type' => 'general', 'fill' => 67],
            ['zone_code' => 'ZONE-02', 'loc' => 'Bus Station', 'type' => 'general', 'fill' => 88],
            ['zone_code' => 'ZONE-12', 'loc' => 'Kombolcha University', 'type' => 'recyclable', 'fill' => 35],
            ['zone_code' => 'ZONE-10', 'loc' => 'Industrial Zone A', 'type' => 'hazardous', 'fill' => 55],
            ['zone_code' => 'ZONE-03', 'loc' => 'Kebele 03 Main Road', 'type' => 'organic', 'fill' => 78],
            ['zone_code' => 'ZONE-05', 'loc' => 'Sports Complex', 'type' => 'general', 'fill' => 22],
            ['zone_code' => 'ZONE-04', 'loc' => 'Health Center Zone 4', 'type' => 'hazardous', 'fill' => 95],
            ['zone_code' => 'ZONE-11', 'loc' => 'Market Street 1', 'type' => 'general', 'fill' => 70],
            ['zone_code' => 'ZONE-01', 'loc' => 'Kebele 01 School', 'type' => 'general', 'fill' => 45],
        ];

        foreach ($binData as $idx => $b) {
            $zone = Zone::where('code', $b['zone_code'])->first();
            WasteBin::create([
                'bin_code' => 'BIN-'.str_pad($idx + 1, 3, '0', STR_PAD_LEFT),
                'zone_id' => $zone->id,
                'location_description' => $b['loc'],
                'waste_type' => $b['type'],
                'fill_level' => $b['fill'],
                'status' => $b['fill'] >= 85 ? 'full' : 'active',
                'is_smart' => true,
            ]);
        }

        // ===== ROUTE =====
        $collector1 = User::where('email', 'dawit@smartwaste.et')->first();
        $route = CollectionRoute::create([
            'name' => 'Zone 1 Morning Route',
            'assigned_collector_id' => $collector1->id,
            'total_distance_km' => 12.5,
            'start_time' => '07:00:00',
            'frequency' => 'daily',
            'status' => 'active',
        ]);

        // Assign first 3 bins to route
        WasteBin::limit(3)->get()->each(function ($bin, $i) use ($route) {
            $route->bins()->attach($bin->id, ['sequence' => $i + 1]);
        });

        // ===== SAMPLE REPORTS =====
        $citizen1 = User::where('email', 'mulugeta@email.com')->first();
        $zone2 = Zone::where('code', 'ZONE-02')->first();
        Report::create([
            'citizen_id' => $citizen1->id,
            'zone_id' => $zone2->id,
            'issue_type' => 'overflowing_bin',
            'priority' => 'high',
            'location_description' => 'Kombolcha Market – main entrance',
            'description' => 'The bin at the market entrance is overflowing and causing a bad smell.',
            'status' => 'pending',
        ]);
    }
}
