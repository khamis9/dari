<?php

namespace App\Console\Commands;

use App\Enums\ContractType;
use App\Enums\PropertyType;
use App\Enums\Region;
use App\Enums\Role;
use App\Enums\ServiceFrequency;
use App\Enums\ServiceStatus;
use App\Enums\ServiceSubtype;
use App\Enums\SplitMode;
use App\Models\Announcement;
use App\Models\Attachment;
use App\Models\Contract;
use App\Models\Expense;
use App\Models\Lease;
use App\Models\MaintenancePhoto;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\PettyCashEntry;
use App\Models\Property;
use App\Models\RentPayment;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\User;
use App\Notifications\Admin\PettyCashAwaitingApproval;
use App\Notifications\MaintenanceStatusChanged;
use App\Notifications\NewAnnouncement;
use App\Notifications\NewExpense;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * LOCAL ONLY: wipes the database and fills it with realistic demo data for a client demo.
 * Money goes through the real code (Expense::recalculateCharges, the notifications), never raw inserts.
 */
class DemoSeed extends Command
{
    protected $signature = 'demo:seed {--no-wipe : Skip migrate:fresh (the tests run inside a transaction)}';

    protected $description = 'Local only: wipe the database and load realistic demo data (properties, clients, contracts, expenses, payments)';

    private const TZ = 'Asia/Beirut';

    /** Building => [region, location, cadastral plot, photo file, units [label, floor, m2, client key], announcements]. */
    private function buildings(): array
    {
        return [
            'Sahat Residence' => [
                'region' => Region::Beirut,
                'plot' => '1245',
                'address' => 'Sioufi Street, Achrafieh, Beirut',
                'photo' => 'building1.jpg',
                'notes' => 'Generator shared with the neighbouring building. Shared roof access.',
                'apartments' => [
                    ['1A', 1, 125, 'Nadine Khoury'], ['1B', 1, 140, 'Elie Abi Nader'],
                    ['2A', 2, 165, 'Georges Haddad'], ['2B', 2, 180, 'Rima Sleiman'],
                    ['3A', 3, 125, 'Karim Mansour'], ['3B', 3, 140, 'Demo Client'],
                    ['4A', 4, 195, 'Maya Fakhoury'], ['4B', 4, 210, 'Antoine Daher'],
                ],
                'announcements' => [
                    [48, 'Annual meeting', 'The annual meeting is on Sunday at 6 pm in the lobby. We will go over the expenses of the year and the elevator renovation quote. Please attend or send a representative.'],
                    [27, 'Water tank cleaning', 'The water tank on the roof will be cleaned this Thursday from 9 am to 1 pm. Water will be cut during that time. Please store what you need.'],
                    [11, 'Generator schedule changed', 'Starting this week the generator runs when the public electricity is off, 24 hours a day. Diesel consumption is higher, so expenses will reflect that.'],
                    [1, 'Elevator maintenance tomorrow', 'The elevator will be out of service tomorrow between 10 am and 12 noon for its monthly maintenance. Thank you for your understanding.'],
                ],
            ],
            'Cedars Building' => [
                'region' => Region::Baabda,
                'plot' => '3310',
                'address' => 'Hazmieh Main Road, Hazmieh, Baabda',
                'photo' => 'building2.jpg',
                'notes' => 'Entrance gate code changes every 6 months.',
                'apartments' => [
                    ['1A', 1, 110, 'Layal Nassar'], ['1B', 1, 135.5, 'Walid Chehab'],
                    ['2A', 2, 150, 'Hala Jabbour'], ['2B', 2, 170, 'Ziad Saab'],
                    ['3A', 3, 185, 'Carla Rahme'], ['3B', 3, 220, 'Fadi Tannous'],
                ],
                'announcements' => [
                    [52, 'New entrance door', 'The entrance door lock was replaced. Each apartment received two new keys from the building keeper.'],
                    [30, 'Parking reminder', 'Please keep the shared driveway clear, especially in the morning. Visitors should park on the street.'],
                    [4, 'Stairs repainting', 'The stairwell will be repainted next week. Please avoid leaving items on the landings.'],
                ],
            ],
            'Marina Tower' => [
                'region' => Region::Beirut,
                'plot' => '872',
                'address' => 'Jnah Waterfront Road, Jnah, Beirut',
                'photo' => 'building3.jpg',
                'notes' => 'Two elevators. Roof access only with the building keeper.',
                'apartments' => [
                    ['2A', 2, 130, 'Mira Bou Khalil'], ['2B', 2, 145, 'Samir Hobeika'],
                    ['3A', 3, 160, 'Joumana Azar'], ['3B', 3, 175, 'Rami Karam'],
                    ['4A', 4, 190, 'Tania Gemayel'], ['4B', 4, 205, 'Georges Haddad'],
                    ['5A', 5, 220, 'Pierre Eid'],
                ],
                'announcements' => [
                    [60, 'Welcome to the new building keeper', 'Please welcome Mr. Hassan, who joins us as building keeper. He is available from 7 am to 7 pm.'],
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
        ['Building keeper salary', 1, 430],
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
        'Villa Faqra|' => 120,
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
            $this->warn('DEMO_OWNER_PHONE is empty: Demo Client gets the fake number 03 000 099, so WhatsApp buttons will not reach you.');
        }

        mt_srand(2026);

        $this->warn('Wiping the database: '.config('database.default'));
        if (! $this->option('no-wipe')) {
            Artisan::call('migrate:fresh', ['--force' => true]);
        }

        // The admin, from ADMIN_* in .env (the same seeder as production).
        Artisan::call('db:seed', ['--force' => true]);

        // Payments are collected by the admin: a payment records whoever is logged in when it is saved.
        Auth::setUser(User::where('role', Role::Admin)->firstOrFail());

        // Notifications are queued: send them now, so no worker is needed and the demo data is complete.
        config(['queue.default' => 'sync']);

        Storage::disk('public')->deleteDirectory('buildings');
        Storage::disk('public')->deleteDirectory('properties');
        Storage::disk('local')->deleteDirectory('announcements');
        Storage::disk(MaintenancePhoto::DISK)->deleteDirectory(MaintenancePhoto::FOLDER);
        Storage::disk(Attachment::DISK)->deleteDirectory(Attachment::FOLDER);

        $today = Date::now(self::TZ)->startOfDay();
        $owners = [];
        $fakeNumber = 0;
        $demoOwner = null;

        try {
            DB::transaction(function () use (&$owners, &$fakeNumber, &$demoOwner, $demoPhone, $password, $today): void {
                $buildings = [];

                foreach ($this->buildings() as $name => $data) {
                    $building = Property::create([
                        'type' => PropertyType::Building,
                        'name' => $name,
                        'region' => $data['region'],
                        'location' => $data['address'],
                        'cadastral_plot' => $data['plot'],
                        'cadastral_block' => 'B',
                        'notes' => $data['notes'],
                    ]);
                    $this->attachPhoto($building, $data['photo']);

                    foreach ($data['apartments'] as [$label, $floor, $area, $ownerName]) {
                        if (! isset($owners[$ownerName])) {
                            $isDemo = $ownerName === 'Demo Client';
                            $owner = new User([
                                'name' => $ownerName,
                                'username' => $isDemo ? 'demo' : str_replace(' ', '.', mb_strtolower($ownerName)),
                                'phone' => $isDemo ? $demoPhone : sprintf('03000%03d', ++$fakeNumber),
                                // English for Demo Client so its notifications read in English on the demo.
                                'locale' => $isDemo ? 'en' : null,
                                'password' => $password,
                            ]);
                            // Active accounts with DEMO_PASSWORD: no setup link needed on the demo.
                            $owner->forceFill(['role' => Role::Client, 'password_set_at' => now()])->save();
                            $owners[$ownerName] = $owner;
                            $demoOwner = $isDemo ? $owner : $demoOwner;
                        }

                        Property::create([
                            'type' => PropertyType::Apartment,
                            'building_id' => $building->id,
                            'owner_id' => $owners[$ownerName]->id,
                            'name' => $label,
                            'cadastral_section' => (string) ($floor * 10 + ord($label[1]) - 64),
                            'floor' => $floor,
                            'area' => $area,
                        ]);
                    }

                    $buildings[$name] = [$building, $data['announcements']];
                }

                foreach ($buildings as $name => [$building, $announcements]) {
                    $this->seedBuilding($building, $announcements, $today);
                }

                $villa = $this->seedVilla($owners['Demo Client'], $today);
                $this->seedContracts($owners, $villa, $today);
                $this->seedPayments($today);
                $this->seedContacts($owners, $buildings, $password);
                $this->seedLeases($villa, $password, $today);
                $this->seedMaintenance($owners['Demo Client'], $villa, $today);
                $this->seedServices($owners, $villa, $today);
                $this->seedPettyCash($password, $today);
            });

            // The rent, renewal and follow-up payment reminders, as the daily commands send them: nobody is logged in.
            Auth::forgetUser();
            Artisan::call('notifications:rent-reminders');
            Artisan::call('notifications:follow-ups');
        } finally {
            Date::setTestNow();
            // The admin was only "logged in" to collect the demo payments.
            Auth::forgetUser();
        }

        $this->markNotificationsRead($demoOwner);

        $this->info('Demo data ready.');
        $this->line('Admin:  '.config('building.admin.username').' / (ADMIN_PASSWORD)');
        $this->line('Clients: demo (phone '.$demoPhone.') and e.g. nadine.khoury, georges.haddad / (DEMO_PASSWORD)');
        $this->line('Building keeper: concierge / (DEMO_PASSWORD)');
        $this->line('Building responsible, owners\' union: responsible / (DEMO_PASSWORD), sees the accounts of Sahat Residence but not of Cedars Building');
        $this->line('Tenant: tenant / (DEMO_PASSWORD)');

        return self::SUCCESS;
    }

    private function attachPhoto(Property $building, string $file): void
    {
        $path = storage_path('app/demo/'.$file);
        if (! is_file($path)) {
            return;
        }

        $building->photo_path = Storage::disk('public')->putFileAs('properties', new File($path), 'demo-'.$file);
        $building->save();
    }

    /**
     * Expenses and announcements in date order, each created "on its day" so the dates on created_at and on
     * the owners' notifications make sense.
     *
     * @param  list<array{0: int, 1: string, 2: string}>  $announcements  [days ago, title, body]
     */
    private function seedBuilding(Property $building, array $announcements, CarbonInterface $today): void
    {
        $apartments = $building->units()->count();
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
                $expense = new Expense(['property_id' => $building->id]);
                $expense->fill(['title' => $title, 'amount_cents' => $cents, 'expense_date' => $date->toDateString(), 'notes' => $text])->save();
                $expense->recalculateCharges();
                NewExpense::sendFor($expense);
            } else {
                $announcement = Announcement::create([
                    'property_id' => $building->id,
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
     * A standalone villa that the company manages directly for Demo Client, with its own expenses.
     */
    private function seedVilla(User $client, CarbonInterface $today): Property
    {
        $villa = Property::create([
            'type' => PropertyType::Villa,
            'owner_id' => $client->id,
            'name' => 'Villa Faqra',
            'region' => Region::Keserwan,
            'location' => 'Faqra Club Road, Kfardebian',
            'cadastral_plot' => '512',
            'cadastral_section' => '3',
            'cadastral_block' => 'A',
            'area' => 420,
            'notes' => 'Keys with the guard at the club gate.',
        ]);

        $expenses = [
            [75, 'Garden maintenance', 18000],
            [52, 'Pool cleaning', 9500],
            [30, 'Garden maintenance', 18000],
            [8, 'Water heater repair', 26500],
        ];

        foreach ($expenses as [$daysAgo, $title, $cents]) {
            $date = $today->copy()->subDays($daysAgo);
            Date::setTestNow($date->copy()->setTime(10, 0));
            $expense = Expense::create([
                'property_id' => $villa->id,
                'title' => $title,
                'amount_cents' => $cents,
                'split_mode' => SplitMode::Manual,
                'expense_date' => $date->toDateString(),
            ]);
            $expense->chargeManually([$villa->id => $cents]);
            NewExpense::sendFor($expense);
        }

        Date::setTestNow();

        return $villa;
    }

    /**
     * Demo Client: a yearly contract with a fee on the villa, renewing in 18 days (so the renewals panel shows).
     * Others: a one-time contract and a yearly one without a fee. Everyone else has no contract yet.
     *
     * @param  array<string, User>  $clients
     */
    private function seedContracts(array $clients, Property $villa, CarbonInterface $today): void
    {
        $start = $today->copy()->addDays(18)->subYear();
        Date::setTestNow($start->copy()->setTime(9, 0));
        $contract = Contract::create([
            'client_id' => $clients['Demo Client']->id,
            'type' => ContractType::Yearly,
            'starts_on' => $start->toDateString(),
            'renews_on' => $start->copy()->addYear()->toDateString(),
            'yearly_fee_cents' => 60000,
            'fee_property_id' => $villa->id,
        ]);
        $contract->chargeFee($start);
        Date::setTestNow();

        Contract::create([
            'client_id' => $clients['Nadine Khoury']->id,
            'type' => ContractType::OneTime,
            'starts_on' => $today->copy()->subDays(200)->toDateString(),
        ]);

        $start = $today->copy()->subDays(100);
        Contract::create([
            'client_id' => $clients['Georges Haddad']->id,
            'type' => ContractType::Yearly,
            'starts_on' => $start->toDateString(),
            'renews_on' => $start->copy()->addYear()->toDateString(),
        ]);
    }

    /**
     * Building contacts: a concierge at Sahat Residence and Marina Tower; Demo Client appointed by the company at
     * Sahat Residence (Fadi Tannous at Cedars Building); and the owners' union responsible of both buildings, who
     * sees the accounts of Sahat Residence only.
     *
     * @param  array<string, User>  $clients
     * @param  array<string, array{0: Property, 1: array}>  $buildings
     */
    private function seedContacts(array $clients, array $buildings, string $password): void
    {
        $concierges = [
            'Sahat Residence' => ['Abu Ali Hamdan', 'concierge', '03000098'],
            'Marina Tower' => ['Hassan Mrad', 'hassan.mrad', '03000097'],
        ];

        foreach ($concierges as $buildingName => [$name, $username, $phone]) {
            $concierge = new User(['name' => $name, 'username' => $username, 'phone' => $phone, 'password' => $password]);
            $concierge->forceFill(['role' => Role::Concierge, 'password_set_at' => now()])->save();
            $buildings[$buildingName][0]->forceFill(['concierge_id' => $concierge->id])->save();
        }

        $buildings['Sahat Residence'][0]->forceFill(['representative_id' => $clients['Demo Client']->id])->save();
        $buildings['Cedars Building'][0]->forceFill(['representative_id' => $clients['Fadi Tannous']->id])->save();

        $responsible = new User(['name' => 'Salim Barakat', 'username' => 'responsible', 'phone' => '03000092', 'password' => $password]);
        $responsible->forceFill(['role' => Role::UnionResponsible, 'password_set_at' => now()])->save();
        $buildings['Sahat Residence'][0]->forceFill(['union_responsible_id' => $responsible->id, 'union_sees_accounts' => true])->save();
        $buildings['Cedars Building'][0]->forceFill(['union_responsible_id' => $responsible->id])->save();
    }

    /**
     * Cash payments in 1-3 whole-dollar instalments, so each apartment lands where PAYMENT_PLAN says.
     */
    private function seedPayments(CarbonInterface $today): void
    {
        $apartments = Property::query()->chargeable()->with('building')->withSum('charges', 'amount_cents')->get();

        foreach ($apartments as $apartment) {
            $plan = self::PAYMENT_PLAN[($apartment->building?->name ?? $apartment->name).'|'.($apartment->building ? $apartment->name : '')] ?? 'settled';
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
                    'property_id' => $apartment->id,
                    'amount_cents' => $amount,
                    'payment_date' => $date->toDateString(),
                    'method' => 'cash',
                    'notes' => mt_rand(0, 3) === 0 ? 'Paid in cash to the manager' : null,
                ]);
            }
        }

        Date::setTestNow();
    }

    /**
     * Rentals:
     * - Demo Tenant (login "tenant") rents Sahat Residence 3B monthly: a lease renewed from last year's, the
     *   rent going up in year 2, and this month's rent only partly paid.
     * - Omar Itani rents Marina Tower 3A every 3 months, year 2 dearer, the next rent due in 5 days.
     * - Lina Sabbagh rents Villa Faqra, paid yearly, renewing in 40 days.
     */
    private function seedLeases(Property $villa, string $password, CarbonInterface $today): void
    {
        $tenant = function (string $name, string $username, string $phone, ?string $locale) use ($password): User {
            $user = new User(['name' => $name, 'username' => $username, 'phone' => $phone, 'locale' => $locale, 'password' => $password]);
            $user->forceFill(['role' => Role::Tenant, 'password_set_at' => now()])->save();

            return $user;
        };

        $unit = fn (string $building, string $label): Property => Property::query()
            ->where('name', $label)
            ->whereHas('building', fn ($q) => $q->where('name', $building))
            ->firstOrFail();

        $demo = $tenant('Demo Tenant', 'tenant', '03000096', 'en');
        $apartment = $unit('Sahat Residence', '3B');
        $start = $today->copy()->startOfMonth()->subMonths(10);

        $earlier = $this->lease($apartment, $demo, $start->copy()->subYear(), $start->copy()->subDay(), 1, [1 => 900000]);
        $current = $this->lease($apartment, $demo, $start, $start->copy()->addYears(2)->subDay(), 1, [1 => 960000, 2 => 1020000],
            notes: 'Key handed over at signing. Parking spot 3.', previous: $earlier);
        $this->payInstallments($earlier, $today);
        $this->payInstallments($current, $today, partLast: 40000);

        $omar = $tenant('Omar Itani', 'omar.itani', '03000095', null);
        $start = $today->copy()->addDays(5)->subMonths(15);
        $quarterly = $this->lease($unit('Marina Tower', '3A'), $omar, $start, $start->copy()->addYears(2)->subDay(), 3, [1 => 1200000, 2 => 1320000],
            notes: 'Pays at the office.');
        $this->payInstallments($quarterly, $today);

        $lina = $tenant('Lina Sabbagh', 'lina.sabbagh', '03000094', null);
        $end = $today->copy()->addDays(40);
        $yearly = $this->lease($villa, $lina, $end->copy()->subYear()->addDay(), $end, 12, [1 => 1800000], notes: 'Summer lease, furnished.');
        $this->payInstallments($yearly, $today);
    }

    /** @param  array<int, int>  $rents  year number => yearly rent in cents */
    private function lease(Property $property, User $tenant, CarbonInterface $start, CarbonInterface $end, int $frequency, array $rents, ?string $notes = null, ?Lease $previous = null): Lease
    {
        $signed = $start->copy()->subDays(12);
        Date::setTestNow($signed->copy()->setTime(10, 0));

        $lease = Lease::create([
            'property_id' => $property->id,
            'tenant_id' => $tenant->id,
            'previous_lease_id' => $previous?->id,
            'starts_on' => $start->toDateString(),
            'ends_on' => $end->toDateString(),
            'signed_on' => $signed->toDateString(),
            'renews_on' => $end->toDateString(),
            'frequency_months' => $frequency,
            'notes' => $notes,
        ]);
        $lease->saveRents($rents);
        $lease->generateInstallments();

        Date::setTestNow();

        return $lease;
    }

    /**
     * Pays every installment due before today in full, a few days after its due date, except the last one when
     * $partLast is given: only that much of it is paid.
     */
    private function payInstallments(Lease $lease, CarbonInterface $today, ?int $partLast = null): void
    {
        $due = $lease->installments()->whereDate('due_on', '<=', $today->toDateString())->get();

        foreach ($due as $i => $installment) {
            $last = $i === $due->count() - 1;
            $amount = $last && $partLast !== null ? $partLast : $installment->amount_cents;
            $date = $installment->due_on->copy()->addDays(mt_rand(0, 4));
            $date = $date->gt($today) ? $today->copy() : $date;

            Date::setTestNow($date->copy()->setTime(12, 0));
            RentPayment::create([
                'lease_id' => $lease->id,
                'rent_installment_id' => $installment->id,
                'amount_cents' => $amount,
                'payment_date' => $date->toDateString(),
                'method' => 'cash',
            ]);
        }

        Date::setTestNow();
    }

    /**
     * Maintenance requests at every stage, from a client, a tenant, the concierge and the owners' union responsible; the finished ones have
     * before and after photos, and the generator's cost was charged to Sahat Residence by area.
     */
    private function seedMaintenance(User $client, Property $villa, CarbonInterface $today): void
    {
        $sahat = Property::query()->buildings()->where('name', 'Sahat Residence')->firstOrFail();
        $apartment = $sahat->units()->where('name', '3B')->firstOrFail();
        $concierge = User::where('username', 'concierge')->firstOrFail();
        $tenant = User::where('username', 'tenant')->firstOrFail();
        $cedars = Property::query()->buildings()->where('name', 'Cedars Building')->firstOrFail();

        $requests = [
            [40, $villa, $client, 'fixing', 'low', 'The garden gate does not close all the way.', 'closed', 'Abu Ali', null],
            [21, $sahat, $concierge, 'electrical', 'urgent', 'The generator does not start by itself when the electricity cuts.', 'completed', 'Generator Service Co.', 24000],
            [9, $apartment, $tenant, 'sanitary', 'normal', 'The kitchen tap leaks, the cabinet under it is always wet.', 'in_progress', 'Elias, plumber', 4500],
            [5, $cedars, $cedars->unionResponsible, 'fixing', 'normal', 'The entrance gate closes too fast.', 'received', null, null],
            [3, $sahat, $client, 'other', 'normal', 'The lobby intercom rings but nobody can be heard.', 'assigned', 'Intercom technician', null],
            [2, $villa, $client, 'electrical', 'low', 'Two lights by the pool are out.', 'received', null, null],
            [0, $apartment, $tenant, 'electrical', 'urgent', 'The breaker trips every time the water heater is on.', 'submitted', null, null],
        ];

        foreach ($requests as [$daysAgo, $property, $requester, $category, $priority, $description, $status, $assignee, $cents]) {
            Date::setTestNow($today->copy()->subDays($daysAgo)->setTime(8, 40));

            $request = MaintenanceRequest::create([
                'property_id' => $property->id,
                'requester_id' => $requester->id,
                'category' => $category,
                'priority' => $priority,
                'description' => $description,
                'assigned_to' => $assignee,
                'cost_cents' => $cents,
                'notes' => $cents === null ? null : 'Invoice kept at the office.',
            ]);

            if ($status !== 'submitted') {
                $request->update(['status' => $status]);
                MaintenanceStatusChanged::sendFor($request);
            }
            if (in_array($status, ['completed', 'closed', 'in_progress'], true)) {
                $this->attachWorkPhotos($request, $status === 'in_progress' ? ['before'] : ['before', 'after']);
            }
            if ($status === 'completed') {
                $expense = Expense::create(['property_id' => $property->id, 'title' => 'Generator repair', 'amount_cents' => $cents, 'expense_date' => now()->toDateString()]);
                $expense->recalculateCharges();
                NewExpense::sendFor($expense);
                $request->expense()->associate($expense)->save();
            }
        }

        Date::setTestNow();
    }

    /** @param  list<string>  $kinds */
    private function attachWorkPhotos(MaintenanceRequest $request, array $kinds): void
    {
        foreach ($kinds as $position => $kind) {
            $file = storage_path('app/demo/building'.($position + 1).'.jpg');

            if (is_file($file)) {
                $path = Storage::disk(MaintenancePhoto::DISK)->putFile(MaintenancePhoto::FOLDER, new File($file));
                $request->photos()->create(['kind' => $kind, 'path' => $path, 'position' => $position + 1]);
            }
        }
    }

    /**
     * Services of every type: municipality fees and bills paid and charged to the client, monthly cleaning with
     * its invoices, pest control, and work for a client without a property. Some are overdue or due soon.
     *
     * @param  array<string, User>  $clients
     */
    private function seedServices(array $clients, Property $villa, CarbonInterface $today): void
    {
        $building = fn (string $name): Property => Property::query()->buildings()->where('name', $name)->firstOrFail();
        $sahat = $building('Sahat Residence');
        $marina = $building('Marina Tower');
        $apartment = $sahat->units()->where('name', '3B')->firstOrFail();

        // [for, sub-type, title, frequency, next date in days, usual cost, times done before, charged, notes]
        $services = [
            [$villa, ServiceSubtype::MunicipalityFees, null, ServiceFrequency::Yearly, 5, 42000, 1, true, 'Paid at the Kfardebian municipality, bring the owner’s ID copy.'],
            [$apartment, ServiceSubtype::MunicipalityFees, null, ServiceFrequency::Yearly, -3, 26500, 1, true, null],
            [$apartment, ServiceSubtype::Electricity, 'EDL bill', ServiceFrequency::Monthly, 12, 3800, 2, true, null],
            [$villa, ServiceSubtype::Telephone, 'Ogero line and internet', ServiceFrequency::Monthly, 20, 2500, 1, true, null],
            [$sahat, ServiceSubtype::Cleaning, 'Stairs and lobby', ServiceFrequency::Monthly, 2, 15000, 3, false, 'Every floor, and the windows of the lobby.'],
            [$marina, ServiceSubtype::Cleaning, null, ServiceFrequency::TwiceMonthly, 9, 12000, 2, false, null],
            [$sahat, ServiceSubtype::PestControl, null, ServiceFrequency::Quarterly, -6, 9000, 1, false, 'Garbage room and basement.'],
            [$villa, ServiceSubtype::PestControl, null, ServiceFrequency::Yearly, 48, 12000, 0, false, null],
            [$clients['Nadine Khoury'], ServiceSubtype::Inheritance, null, ServiceFrequency::OneTime, 30, null, 0, false, 'Waiting for the court papers.'],
            [$clients['Georges Haddad'], ServiceSubtype::Selling, 'Selling the land in Batroun', ServiceFrequency::OneTime, null, null, 0, false, null],
            [$villa, ServiceSubtype::BuyingGoods, null, ServiceFrequency::OnRequest, null, null, 1, true, null],
            [$marina, ServiceSubtype::Painting, 'Painting the entrance', ServiceFrequency::OneTime, null, 85000, 1, false, null],
        ];

        foreach ($services as $i => [$for, $subtype, $title, $frequency, $inDays, $cost, $times, $charged, $notes]) {
            Date::setTestNow($today->copy()->subDays(100)->setTime(9, 0));
            $service = Service::create([
                'property_id' => $for instanceof Property ? $for->id : null,
                'client_id' => $for instanceof User ? $for->id : null,
                'subtype' => $subtype,
                'title' => $title,
                'frequency' => $frequency,
                'cost_cents' => $cost,
                'notes' => $notes,
            ]);

            $next = $inDays === null ? null : $today->copy()->addDays($inDays);

            for ($k = $times; $k > 0; $k--) {
                $due = $next === null ? $today->copy()->subDays(14) : match ($frequency) {
                    ServiceFrequency::Monthly => $next->copy()->subMonthsNoOverflow($k),
                    ServiceFrequency::TwiceMonthly => $next->copy()->subDays(15 * $k),
                    ServiceFrequency::Quarterly => $next->copy()->subMonthsNoOverflow(3 * $k),
                    default => $next->copy()->subYearsNoOverflow($k),
                };

                if ($frequency !== ServiceFrequency::OnRequest) {
                    $service->planNext($due->toDateString());
                }
                Date::setTestNow($due->copy()->setTime(10, 30));
                $item = $service->record($service->openItem?->id, ['done_on' => $due->toDateString(), 'amount_cents' => $cost ?? 6400, 'notes' => null],
                    charge: $charged && $for instanceof Property ? $for : null);

                if ($item !== null) {
                    $this->attachDemoPdf($item, $service->type->isPayment() ? 'receipt' : 'invoice', $due);
                }
            }

            Date::setTestNow();

            if ($next !== null) {
                $service->planNext($next->toDateString());
            } elseif ($frequency === ServiceFrequency::OneTime && $times === 0) {
                $service->planNext(null);
                $service->update(['status' => ServiceStatus::InProgress]);
            }

            if ($i === 8) {
                $this->attachDemoPdf($service, 'family-register', $today);
            }
        }

        $contract = $clients['Demo Client']->contract;
        if ($contract !== null) {
            $this->attachDemoPdf($contract, 'signed-contract', $contract->starts_on);
        }
        $lease = Lease::query()->latest('id')->first();
        if ($lease !== null) {
            $this->attachDemoPdf($lease, 'signed-lease', $lease->starts_on);
        }
    }

    /** A second admin, cash given to both, and spendings at every stage, each with its receipt. */
    private function seedPettyCash(string $password, CarbonInterface $today): void
    {
        $admin = User::where('role', Role::Admin)->firstOrFail();
        $maya = new User(['name' => 'Maya Saab', 'username' => 'maya.saab', 'phone' => '03000093', 'password' => $password]);
        $maya->forceFill(['role' => Role::Admin, 'password_set_at' => now()])->save();

        // [days ago, holder, given?, amount, description, approved? (null: awaiting)]
        $entries = [
            [40, $maya, true, 50000, 'From the office safe', true],
            [34, $admin, true, 30000, null, true],
            [31, $maya, false, 6450, 'Light bulbs for Sahat Residence', true],
            [18, $maya, false, 12800, 'Cleaning products', true],
            [12, $admin, false, 4200, 'Copies of the Marina Tower keys', true],
            [9, $maya, false, 9900, 'Taxi and parking', false],
            [2, $maya, false, 3575, 'Stamps for the municipality papers', null],
            [0, $admin, false, 7800, 'Padlock and chain for the generator room', null],
        ];

        foreach ($entries as [$daysAgo, $holder, $given, $cents, $description, $approved]) {
            $date = $today->copy()->subDays($daysAgo);
            Date::setTestNow($date->copy()->setTime(13, 15));

            $entry = PettyCashEntry::create([
                'holder_id' => $holder->id,
                'kind' => $given ? PettyCashEntry::GIVEN : PettyCashEntry::SPENT,
                'amount_cents' => $cents,
                'entry_date' => $date->toDateString(),
                'description' => $description,
                'recorded_by_id' => $given ? $admin->id : $holder->id,
            ]);

            if ($given) {
                continue;
            }

            $this->attachDemoPdf($entry, 'receipt', $date);
            $photo = storage_path('app/demo/building1.jpg');
            if (is_file($photo)) {
                $this->storeDemoFile($entry, (string) file_get_contents($photo), 'receipt.jpg', 'image/jpeg');
            }

            if ($approved === null) {
                PettyCashAwaitingApproval::sendFor($entry);
            } else {
                $entry->decide($admin, $entry->version(), $approved ? null : 'Please use the company account for taxis.');
            }
        }

        Date::setTestNow();
    }

    /** A one-page PDF that only says what it stands for. */
    private function attachDemoPdf(Service|ServiceItem|PettyCashEntry|Contract|Lease $record, string $name, CarbonInterface $date): void
    {
        $text = ucfirst(str_replace('-', ' ', $name)).' (demo) '.$date->toDateString();
        $stream = "BT /F1 22 Tf 60 760 Td ({$text}) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$object}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n".implode('', array_map(fn (int $o): string => sprintf("%010d 00000 n \n", $o), $offsets))
            ."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";

        $this->storeDemoFile($record, $pdf, $name.'-'.$date->format('Y-m').'.pdf', 'application/pdf');
    }

    private function storeDemoFile(Service|ServiceItem|PettyCashEntry|Contract|Lease $record, string $contents, string $name, string $mime): void
    {
        $path = Attachment::FOLDER.'/'.Str::random(40).'.'.pathinfo($name, PATHINFO_EXTENSION);
        Storage::disk(Attachment::DISK)->put($path, $contents);

        $record->attachments()->create(['path' => $path, 'name' => $name, 'mime' => $mime, 'size' => strlen($contents), 'uploaded_by_id' => Auth::id()]);
    }

    /** Demo Client's notifications are read, except the three newest. */
    private function markNotificationsRead(User $client): void
    {
        $unread = $client->notifications()->latest()->limit(3)->pluck('id');

        $client->notifications()->whereNotIn('id', $unread)->update(['read_at' => now()]);
    }
}
