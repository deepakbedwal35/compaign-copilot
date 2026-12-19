<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\Brand;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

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
        ];
        foreach ($admins as $brandName => $email) {
            $brand = Brand::firstOrCreate(['name' => $brandName]);

            $admin = $brand->users()->firstOrCreate(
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

            $registered = [];
            for ($number = 1; $number <= 24; $number++) {
                $participant = $brand->participants()->firstOrCreate(
                    ['email' => "participant{$number}@example.test"],
                    ['name' => fake()->name(), 'notes' => 'Webinar registration']
                );

                $registered[] = $participant->id;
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

            $this->seedInvitation($admin, $registered, $webinarDate->copy()->subDays(2));
        }
    }

    private function seedInvitation(User $admin, array $registered, Carbon $sentAt): void
    {
        DB::transaction(function () use ($admin, $registered, $sentAt) {
            $brand = $admin->brand;
            $name = "$brand->name webinar reminder";
            if ($brand->campaigns()->where('name', $name)->exists()) {
                return;
            }

            $campaign = $brand->campaigns()->create([
                'name' => $name,
                'subject' => 'Our webinar is this Wednesday',
                'message' => "Thanks for registering! Join us on Wednesday for the $brand->name webinar. Bring your questions for the live Q&A.",
                'status' => 'sent',
                'approved_by' => $admin->id,
                'approved_at' => $sentAt->copy()->subHour(),
                'queued_at' => $sentAt,
                'created_at' => $sentAt->copy()->subHours(2),
                'updated_at' => $sentAt,
            ]);
            foreach ($registered as $id) {
                $campaign->recipients()->create([
                    'participant_id' => $id,
                    'sent_at' => $sentAt,
                    'created_at' => $campaign->created_at,
                    'updated_at' => $sentAt,
                ]);
            }
        });
    }
}
