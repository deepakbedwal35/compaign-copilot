<?php

namespace Database\Seeders;

use App\Models\Attendance;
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
        $webinarDate = now()->startOfWeek()->subWeek()->addDays(2);
        $admins = [
            'Sunrise Yoga' => 'admin1@example.com',
            'Pixel Academy' => 'admin2@example.com',
            'Tech Solutions' => 'admin3@example.com',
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

            $event = $brand->events()->updateOrCreate(
                ['title' => "$brandName Webinar"],
                ['date' => $webinarDate->toDateString()]
            );

            for ($number = 1; $number <= 24; $number++) {
                $participant = $brand->participants()->firstOrCreate(
                    ['email' => "participant{$number}@example.test"],
                    ['name' => fake()->name(), 'notes' => 'Webinar registration']
                );

                $attended = $number % 3 !== 0;
                $reviewed = $attended && $number % 2 === 0;

                Attendance::updateOrCreate(
                    ['event_id' => $event->id, 'participant_id' => $participant->id],
                    [
                        'attended' => $attended,
                        'reviewed_at' => $reviewed ? $webinarDate->copy()->addDay()->toDateString() : null,
                    ]
                );
            }
        }
    }
}
