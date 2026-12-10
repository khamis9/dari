<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\Announcement;
use App\Models\Apartment;
use App\Models\Building;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\NewAnnouncement;
use App\Notifications\NewExpense;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * LOCAL ONLY: wipes the database and fills it with realistic demo data for a client demo.
 * Money goes through the real code (Expense::recalculateCharges, the notifications), never raw inserts.
 */
class DemoSeed extends Command
{
    protected $signature = 'demo:seed {--no-wipe : Skip migrate:fresh (the tests run inside a transaction)}';

    protected $description = 'Local only: wipe the database and load realistic demo data (buildings, owners, expenses, payments)';

    private const TZ = 'Asia/Beirut';

    /** Building => [address, photo file, apartments [label, floor, m2, owner key], announcements]. */
    private function buildings(): array
    {
        return [
            'Sahat Residence' => [
                'address' => 'Sioufi Street, Achrafieh, Beirut',
                'photo' => 'building1.jpg',
                'notes' => 'Generator shared with the neighbouring building. Concierge: Abu Ali.',
                'apartments' => [
                    ['1A', 1, 125, 'Nadine Khoury'], ['1B', 1, 140, 'Elie Abi Nader'],
                    ['2A', 2, 165, 'Georges Haddad'], ['2B', 2, 180, 'Rima Sleiman'],
                    ['3A', 3, 125, 'Karim Mansour'], ['3B', 3, 140, 'Demo Owner'],
                    ['4A', 4, 195, 'Maya Fakhoury'], ['4B', 4, 210, 'Antoine Daher'],
                ],
                'announcements' => [
                    [48, 'Annual owners meeting', 'The annual owners meeting is on Sunday at 6 pm in the lobby. We will go over the expenses of the year and the elevator renovation quote. Please attend or send a representative.'],
                    [27, 'Water tank cleaning', 'The water tank on the roof will be cleaned this Thursday from 9 am to 1 pm. Water will be cut during that time. Please store what you need.'],
                    [11, 'Generator schedule changed', 'Starting this week the generator runs when the public electricity is off, 24 hours a day. Diesel consumption is higher, so expenses will reflect that.'],
                    [1, 'Elevator maintenance tomorrow', 'The elevator will be out of service tomorrow between 10 am and 12 noon for its monthly maintenance. Thank you for your understanding.'],
                ],
            ],
            'Cedars Building' => [
                'address' => 'Hazmieh Main Road, Hazmieh, Baabda',
                'photo' => 'building2.jpg',
                'notes' => 'Entrance gate code changes every 6 months.',
                'apartments' => [
                    ['1A', 1, 110, 'Layal Nassar'], ['1B', 1, 135.5, 'Walid Chehab'],
                    ['2A', 2, 150, 'Hala Jabbour'], ['2B', 2, 170, 'Ziad Saab'],
                    ['3A', 3, 185, 'Carla Rahme'], ['3B', 3, 220, 'Fadi Tannous'],
                ],
                'announcements' => [
                    [52, 'New entrance door', 'The entrance door lock was replaced. Each apartment received two new keys from the concierge.'],
                    [30, 'Parking reminder', 'Please keep the shared driveway clear, especially in the morning. Visitors should park on the street.'],
                    [4, 'Stairs repainting', 'The stairwell will be repainted next week. Please avoid leaving items on the landings.'],
                ],
            ],
            'Marina Tower' => [
                'address' => 'Jnah Waterfront Road, Jnah, Beirut',
                'photo' => 'building3.jpg',
                'notes' => 'Two elevators. Roof access only with the concierge.',
                'apartments' => [
                    ['2A', 2, 130, 'Mira Bou Khalil'], ['2B', 2, 145, 'Samir Hobeika'],
                    ['3A', 3, 160, 'Joumana Azar'], ['3B', 3, 175, 'Rami Karam'],
                    ['4A', 4, 190, 'Tania Gemayel'], ['4B', 4, 205, 'Georges Haddad'],
                    ['5A', 5, 220, 'Pierre Eid'],
                ],
                'announcements' => [
                    [60, 'Welcome to the new concierge', 'Please welcome Mr. Hassan, who joins us as concierge. He is available from 7 am to 7 pm.'],
                    [35, 'Fire safety inspection', 'The civil defense inspection is scheduled for next month. Please keep the corridors free of storage.'],
                    [17, 'Elevator B slower than usual', 'The technician is aware that elevator B is slow and will visit during the monthly maintenance.'],
                    [9, 'Water tank cleaned', 'The water tank was cleaned and the water is safe to use again. Thank you for your patience.'],
                ],
            ],
        ];
    }

    /** Monthly expenses: [title, day of month, base USD for a 7-apartment building, 0 = every month, else month index it happens in]. */
    private const MONTHLY = [
        ['Generator diesel', 6, 420],
        ['Elevator maintenance', 12, 150],
        ['Concierge salary', 1, 430],
        ['Stairs cleaning', 20, 95],
        ['Common electricity', 25, 230],
    ];

    /** What each apartment's owner ends up owing (USD, roughly), 'settled', or 'credit'. Key: "Building|label". */
    private const PAYMENT_PLAN = [
        'Sahat Residence|1A' => 'settled', 'Sahat Residence|1B' => 45, 'Sahat Residence|2A' => 120,
        'Sahat Residence|2B' => 'settled', 'Sahat Residence|3A' => 30, 'Sahat Residence|3B' => 85,
        'Sahat Residence|4A' => 'settled', 'Sahat Residence|4B' => 200,
        'Cedars Building|1A' => 'credit', 'Cedars Building|1B' => 'settled', 'Cedars Building|2A' => 60,
        'Cedars Building|2B' => 25, 'Cedars Building|3A' => 'settled', 'Cedars Building|3B' => 150,
        'Marina Tower|2A' => 'settled', 'Marina Tower|2B' => 40, 'Marina Tower|3A' => 95,
        'Marina Tower|3B' => 'settled', 'Marina Tower|4A' => 70, 'Marina Tower|4B' => 20, 'Marina Tower|5A' => 'settled',
    ];

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Refusing to run: APP_ENV=production. demo:seed wipes the database and is local only.');

            return self::FAILURE;
        }

        $password = config('building.demo.password');
        if (blank($password)) {
            $this->error('Set DEMO_PASSWORD in .env first.');

            return self::FAILURE;
        }

        $demoPhone = config('building.demo.owner_phone');
        if (blank($demoPhone)) {
            $demoPhone = '03000099';
            $this->warn('DEMO_OWNER_PHONE is empty: Demo Owner gets the fake number 03 000 099, so WhatsApp buttons will not reach you.');
        }

        mt_srand(2026);

        $this->warn('Wiping the database: '.config('database.default'));
        if (! $this->option('no-wipe')) {
            Artisan::call('migrate:fresh', ['--force' => true]);
        }

        // The admin, from ADMIN_* in .env (the same seeder as production).
        Artisan::call('db:seed', ['--force' => true]);

        // Notifications are queued: send them now, so no worker is needed and the demo data is complete.
        config(['queue.default' => 'sync']);

        Storage::disk('public')->deleteDirectory('buildings');
        Storage::disk('local')->deleteDirectory('announcements');

        $today = Date::now(self::TZ)->startOfDay();
        $owners = [];
        $fakeNumber = 0;
        $demoOwner = null;

        try {
            DB::transaction(function () use (&$owners, &$fakeNumber, &$demoOwner, $demoPhone, $password, $today): void {
                $buildings = [];

                foreach ($this->buildings() as $name => $data) {
                    $building = Building::create(['name' => $name, 'address' => $data['address'], 'notes' => $data['notes']]);
                    $this->attachPhoto($building, $data['photo']);

                    foreach ($data['apartments'] as [$label, $floor, $area, $ownerName]) {
                        if (! isset($owners[$ownerName])) {
                            $isDemo = $ownerName === 'Demo Owner';
                            $owner = new User([
                                'name' => $ownerName,
                                'username' => $isDemo ? 'demo' : str_replace(' ', '.', mb_strtolower($ownerName)),
                                'phone' => $isDemo ? $demoPhone : sprintf('03000%03d', ++$fakeNumber),
                                // English for Demo Owner so its notifications read in English on the demo.
                                'locale' => $isDemo ? 'en' : null,
                                'password' => $password,
                            ]);
                            // Active accounts with DEMO_PASSWORD: no setup link needed on the demo.
                            $owner->forceFill(['role' => Role::Owner, 'password_set_at' => now()])->save();
                            $owners[$ownerName] = $owner;
                            $demoOwner = $isDemo ? $owner : $demoOwner;
                        }

                        Apartment::create([
                            'building_id' => $building->id,
                            'owner_id' => $owners[$ownerName]->id,
                            'number' => $label,
                            'floor' => $floor,
                            'area' => $area,
                        ]);
                    }

                    $buildings[$name] = [$building, $data['announcements']];
                }

                foreach ($buildings as $name => [$building, $announcements]) {
                    $this->seedBuilding($building, $announcements, $today);
                }

                $this->seedPayments($today);
            });
        } finally {
            Date::setTestNow();
        }

        $this->markNotificationsRead($demoOwner);

        $this->info('Demo data ready.');
        $this->line('Admin:  '.config('building.admin.username').' / (ADMIN_PASSWORD)');
        $this->line('Owners: demo (phone '.$demoPhone.') and e.g. nadine.khoury, georges.haddad / (DEMO_PASSWORD)');

        return self::SUCCESS;
    }

    private function attachPhoto(Building $building, string $file): void
    {
        $path = storage_path('app/demo/'.$file);
        if (! is_file($path)) {
            return;
        }

        $building->photo_path = Storage::disk('public')->putFileAs('buildings', new File($path), 'demo-'.$file);
        $building->save();
    }

    /**
     * Expenses and announcements in date order, each created "on its day" so the dates on created_at and on
     * the owners' notifications make sense.
     *
     * @param  list<array{0: int, 1: string, 2: string}>  $announcements  [days ago, title, body]
     */
    private function seedBuilding(Building $building, array $announcements, CarbonInterface $today): void
    {
        $apartments = $building->apartments()->count();
        $scale = 0.55 + 0.45 * $apartments / 7;
        $events = [];
        $start = $today->copy()->subDays(90);

        // The water tank is cleaned once, in a different month for each building.
        $tankMonthsAgo = $building->id % 3;

        for ($m = 3; $m >= 0; $m--) {
            $month = $today->copy()->startOfMonth()->subMonths($m);

            foreach (self::MONTHLY as [$title, $day, $base]) {
                $date = $month->copy()->day(min($day, $month->daysInMonth));
                if ($date->lt($start) || $date->gt($today)) {
                    continue;
                }
                $usd = round($base * $scale * (0.9 + mt_rand(0, 25) / 100) / 5) * 5;
                $events[] = [$date, 'expense', $title.' - '.$month->format('F'), (int) $usd * 100, null];
            }

            if ($m === $tankMonthsAgo) {
                $date = $month->copy()->day(min(16, $month->daysInMonth));
                if ($date->gte($start) && $date->lte($today)) {
                    $events[] = [$date, 'expense', 'Water tank cleaning', (int) (round(190 * $scale / 5) * 5) * 100, 'Full cleaning and disinfection, with certificate.'];
                }
            }
        }

        foreach ($announcements as [$daysAgo, $title, $body]) {
            $events[] = [$today->copy()->subDays($daysAgo), 'announcement', $title, 0, $body];
        }

        usort($events, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        foreach ($events as [$date, $type, $title, $cents, $text]) {
            Date::setTestNow($date->copy()->setTime(9, 30));

            if ($type === 'expense') {
                $expense = new Expense(['building_id' => $building->id]);
                $expense->fill(['title' => $title, 'amount_cents' => $cents, 'expense_date' => $date->toDateString(), 'notes' => $text])->save();
                $expense->recalculateCharges();
                NewExpense::sendFor($expense);
            } else {
                $announcement = Announcement::create([
                    'building_id' => $building->id,
                    'title' => $title,
                    'body' => $text,
                    'announcement_date' => $date->toDateString(),
                ]);
                NewAnnouncement::sendFor($announcement);
            }
        }

        Date::setTestNow();
    }

    /**
     * Cash payments in 1-3 whole-dollar instalments, so each apartment lands where PAYMENT_PLAN says.
     */
    private function seedPayments(CarbonInterface $today): void
    {
        $apartments = Apartment::query()->with('building')->withSum('charges', 'amount_cents')->get();

        foreach ($apartments as $apartment) {
            $plan = self::PAYMENT_PLAN[$apartment->building->name.'|'.$apartment->number] ?? 'settled';
            $charged = (int) $apartment->charges_sum_amount_cents;

            $paid = match (true) {
                $plan === 'settled' => $charged,
                $plan === 'credit' => $charged + 6000,
                default => max(0, intdiv($charged - $plan * 100, 100) * 100),
            };

            $count = $paid > 40000 ? mt_rand(2, 3) : mt_rand(1, 2);
            $part = intdiv(intdiv($paid, $count), 100) * 100;
            $dates = [];
            for ($i = 0; $i < $count; $i++) {
                $dates[] = $today->copy()->subDays(mt_rand(2, 80));
            }
            usort($dates, fn (CarbonInterface $a, CarbonInterface $b): int => $a <=> $b);

            foreach ($dates as $i => $date) {
                $amount = $i === $count - 1 ? $paid - $part * ($count - 1) : $part;
                if ($amount <= 0) {
                    continue;
                }
                Date::setTestNow($date->copy()->setTime(11, 0));
                Payment::create([
                    'apartment_id' => $apartment->id,
                    'amount_cents' => $amount,
                    'payment_date' => $date->toDateString(),
                    'method' => 'cash',
                    'notes' => mt_rand(0, 3) === 0 ? 'Paid in cash to the manager' : null,
                ]);
            }
        }

        Date::setTestNow();
    }

    /** Demo Owner's notifications are read, except the three newest. */
    private function markNotificationsRead(User $owner): void
    {
        $unread = $owner->notifications()->latest()->limit(3)->pluck('id');

        $owner->notifications()->whereNotIn('id', $unread)->update(['read_at' => now()]);
    }
}
