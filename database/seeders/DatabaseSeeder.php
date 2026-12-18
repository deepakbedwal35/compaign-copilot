<?php

namespace Database\Seeders;

use App\Models\Brand;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();
        $admins = [
            'Sunrise Yoga' => 'admin1@example.com',
            'Pixel Academy' => 'admin2@example.com',
            'Tech Solutions' => 'admin3@example.com'
        ];
        foreach ($admins as $brandName => $email) {
            $brand = Brand::firstOrCreate(['name' => $brandName]);

            $brand->users()->firstOrCreate(
                ['email' => $email],
                [
                    'name' => "$brandName Admin",
                    'password' => 'demo-password',
                ]
            );
        }

        // User::factory()->create([
        //     'name' => 'Test User',
        //     'email' => 'test@example.com',
        // ]);
    }
}
