<?php

namespace Database\Seeders;

use App\Models\Listing;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        // Keep names changed by operators when setup is run a second time.
        $initialized = DB::table('audit_logs')->where('action', 'demo.provisioned')->exists();
        foreach ([
            'categories' => ['Electronics', 'Books', 'Bags', 'Furniture', 'Sports', 'Clothing', 'Other'],
            'pickup_locations' => ['Room G_102', 'DCS Room', 'Library', 'Main Gate', 'Cafeteria'],
            'departments' => ['Computer Science', 'Architecture', 'Library Services', 'Student Affairs'],
        ] as $table => $names) {
            if ($initialized) {
                continue;
            }
            foreach ($names as $name) {
                DB::table($table)->insertOrIgnore(compact('name'));
            }
        }

        foreach ([
            'student' => ['Dara Sok', 'Architecture'],
            'lecturer' => ['Sopheak Lim', 'Computer Science'],
            'staff' => ['Malis Chan', 'Library Services'],
            'admin' => ['Rina Kim', 'Student Affairs'],
        ] as $demo => [$name,$department]) {
            $accounts[$demo] = User::firstOrCreate(['university_id' => "demo-$demo"], [
                'name' => $name, 'department' => $department, 'role' => $demo === 'admin' ? 'staff' : $demo,
                'demo_role' => $demo, 'verified_at' => now(),
            ]);
        }

        $student = $accounts['student'];
        if ($student->demo_role === 'student' && $student->major === null && $student->study_year === null) {
            $student->syncVerifiedStudies('Architecture', 3);
        }

        $this->call(AccessSeeder::class);

        $posts = [
            ['laptop', 'lecturer', '13-inch silver laptop', 'Electronics', 'Good', 'Room G_102', 450, null, 'Lightweight and ready for class. Includes the charger, 8 GB of RAM and a 256 GB drive.'],
            ['books', 'staff', 'Python programming books', 'Books', 'Good', 'DCS Room', null, 3, 'Three copies of an introductory Python textbook with practice exercises. A few notes in pencil.'],
            ['headphones', 'student', 'Wireless headphones', 'Electronics', 'Like new', 'Library', 35, null, 'Comfortable over-ear headphones in ivory. Charging cable included.'],
            ['backpack', 'student', 'Green canvas backpack', 'Bags', 'Good', 'Main Gate', 15, null, 'Room for an A4 sketchbook, water bottle and a change of clothes.'],
            ['camera', 'lecturer', 'Mirrorless camera with lens', 'Electronics', 'Good', 'Room G_102', 195, null, 'Compact silver camera with a kit lens, battery and charger. Happy to show you how it works.'],
            ['calculator', 'staff', 'Scientific calculator', 'Electronics', 'Good', 'DCS Room', null, 1, 'Works well and has a fresh battery. Useful for first-year maths.'],
            ['bottle', 'admin', 'Insulated water bottle', 'Other', 'New', 'Cafeteria', null, 1, 'Unused pink steel bottle left over from our welcome week.'],
            ['keyboard', 'lecturer', 'Compact mechanical keyboard', 'Electronics', 'Like new', 'DCS Room', 40, null, 'Blue and cream keycaps with quiet switches. Connects by USB.'],
            ['bike', 'student', 'City bicycle', 'Sports', 'Good', 'Main Gate', 80, null, 'Teal commuter bike with a bell and kickstand. Recently serviced.'],
            ['lamp', 'student', 'Adjustable desk lamp', 'Furniture', 'Fair', 'Library', null, 1, 'Yellow reading lamp with an adjustable arm. Some marks on the base.'],
            ['chair', 'staff', 'Ergonomic office chair', 'Furniture', 'Good', 'Library', 45, null, 'Adjustable height, cushioned seat and supportive back. Please arrange collection in person.'],
            ['shoes', 'student', 'Green and white sneakers', 'Clothing', 'Like new', 'Cafeteria', 22, null, 'Light canvas sneakers, EU size 39. Worn twice.'],
        ];

        foreach ($posts as $i => [$key,$demo,$title,$category,$condition,$location,$price,$quantity,$description]) {
            $listing = Listing::firstOrCreate(['seed_key' => $key], [
                ...compact('title', 'category', 'condition', 'location', 'price', 'quantity', 'description'),
                'owner_id' => $accounts[$demo]->id, 'type' => $price ? 'sale' : 'donation', 'currency' => $price ? 'USD' : null,
                'collection_times' => $price ? null : 'Monday to Friday, 11 am to 1 pm',
                'instructions' => $price ? null : 'Message me before you arrive and show your approved request at pickup.',
                'created_at' => now()->subMinutes(8 + 45 * $i),
            ]);
            $source = base_path("../demo-media/$key.webp");
            if (is_file($source) && ! $listing->photos()->exists()) {
                $path = "demos/$key.webp";
                Storage::put($path, file_get_contents($source));
                $listing->photos()->create(compact('path'));
            }
        }
    }
}
