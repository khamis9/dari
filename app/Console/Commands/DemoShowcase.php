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
use App\Models\AnnouncementPhoto;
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
use App\Notifications\Admin\NewMaintenanceRequest;
use App\Notifications\Admin\PaymentRecorded;
use App\Notifications\Admin\PettyCashAwaitingApproval;
use App\Notifications\MaintenanceStatusChanged;
use App\Notifications\NewAnnouncement;
use App\Notifications\NewExpense;
use App\Support\Money;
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
 * LOCAL ONLY: wipes the database and fills it with a year of rich, realistic, fictional data so that every
 * screen looks used, for screenshots in the user guides. Money goes through the real code (Expense splitting,
 * Payment receipts, the notifications), never raw inserts. The main admin is yours, from ADMIN_* in .env, and one
 * client who owes money has DEMO_OWNER_PHONE; every other phone number is fake (03 000 NNN).
 */
class DemoShowcase extends Command
{
    protected $signature = 'demo:showcase
        {--force : Wipe and rebuild without asking}
        {--no-wipe : Skip migrate:fresh (the tests run inside a transaction)}
        {--photos= : Folder of photos to use (default storage/app/demo-photos)}';

    protected $description = 'Local only: wipe the database and fill it with a year of rich demo data for user-guide screenshots';

    private const TZ = 'Asia/Beirut';

    private string $password = '';

    private int $phoneCounter = 0;

    /** @var list<string> */
    private array $photos = [];

    private int $photoCursor = 0;

    /** @var list<User> */
    private array $admins = [];

    /** @var list<User> */
    private array $clients = [];

    /** The client who has DEMO_OWNER_PHONE, or null when it is not set. */
    private ?User $phoneClient = null;

    /** @var array<string, Property> */
    private array $buildings = [];

    /** @var list<array{0: CarbonInterface, 1: \Closure}> Cash payments, recorded in date order so receipt numbers follow the calendar. */
    private array $receipts = [];

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Refusing to run: APP_ENV=production. demo:showcase wipes the database and is for local demos only.');

            return self::FAILURE;
        }

        $this->password = (string) config('building.demo.password');
        if ($this->password === '') {
            $this->error('Set DEMO_PASSWORD in .env first: every demo login uses it.');

            return self::FAILURE;
        }

        // Before anything is wiped: without the main admin there is nobody to log in as.
        foreach (['username', 'phone', 'password'] as $key) {
            if (blank(config("building.admin.{$key}"))) {
                $this->error('Set ADMIN_'.strtoupper($key).' in .env first: it is the main admin.');

                return self::FAILURE;
            }
        }

        $phone = config('building.demo.owner_phone');
        if (blank($phone)) {
            $this->warn('DEMO_OWNER_PHONE is empty: every client keeps a fake number, so WhatsApp buttons will not reach you.');
        } elseif (User::normalizePhone($phone) === User::normalizePhone(config('building.admin.phone'))) {
            $this->error('DEMO_OWNER_PHONE and ADMIN_PHONE are the same number: every login needs its own.');

            return self::FAILURE;
        }

        $connection = (string) config('database.default');
        $this->warn('Database: '.$connection.' ('.config("database.connections.{$connection}.database").')');

        if (! $this->option('force') && ! $this->confirm('Wipe this database and rebuild it with demo data?', false)) {
            $this->line('Nothing was changed.');

            return self::SUCCESS;
        }

        $this->photos = $this->findPhotos();
        $this->line($this->photos === []
            ? 'No images in '.$this->photosFolder().': building, announcement and maintenance photos are skipped.'
            : count($this->photos).' photo(s) found in '.$this->photosFolder().'.');

        if (! $this->option('no-wipe')) {
            Artisan::call('migrate:fresh', ['--force' => true]);
        }

        foreach ([['public', 'properties'], ['local', 'announcements'], [MaintenancePhoto::DISK, MaintenancePhoto::FOLDER], [Attachment::DISK, Attachment::FOLDER]] as [$disk, $folder]) {
            Storage::disk($disk)->deleteDirectory($folder);
        }

        mt_srand(2026);
        // Notifications are queued: send them now, so no worker is needed and the data is complete.
        config(['queue.default' => 'sync']);

        $today = Date::now(self::TZ)->startOfDay();

        try {
            DB::transaction(function () use ($today): void {
                Date::setTestNow($today->copy()->subMonths(13)->setTime(9, 0));
                $this->seedPeople();
                $this->seedProperties();
                $this->seedContacts();

                $this->seedBuildingLife($today);
                $this->seedPersonalAnnouncements($today);
                $this->seedStandaloneExpenses($today);
                $this->seedContracts($today);
                $this->seedLeases($today);
                $this->seedMaintenance($today);
                $this->seedServices($today);
                // Last of the money: payments settle everything charged above, whoever charged it.
                $this->seedPayments($today);
                $this->recordReceipts($today);
                $this->givePhoneToClientWhoOwes();
                $this->seedPettyCash($today);
                $this->seedDocuments($today);
            });

            // The daily and monthly reminders, as the scheduler sends them: nobody is logged in.
            Date::setTestNow();
            Auth::forgetUser();
            foreach (['notifications:monthly-reminder', 'notifications:contract-renewals', 'notifications:rent-reminders', 'notifications:follow-ups'] as $reminder) {
                Artisan::call($reminder);
            }
        } finally {
            Date::setTestNow();
            Auth::forgetUser();
        }

        $this->markNotificationsRead();

        $this->info('Demo data ready.');
        $this->printLogins();

        return self::SUCCESS;
    }

    // ------------------------------------------------------------------ people

    /** [English, Arabic]: the first 40 are clients (34 own a unit, 6 are new), then tenants, building contacts and admins. */
    private function names(): array
    {
        return [
            'clients' => [
                ['Nadine Khoury', 'نادين خوري'], ['Elie Abi Nader', 'إيلي أبي نادر'], ['Georges Haddad', 'جورج حداد'],
                ['Rima Sleiman', 'ريما سليمان'], ['Karim Mansour', 'كريم منصور'], ['Maya Fakhoury', 'مايا فاخوري'],
                ['Antoine Daher', 'أنطوان ضاهر'], ['Layal Nassar', 'ليال نصار'], ['Walid Chehab', 'وليد شهاب'],
                ['Hala Jabbour', 'هالة جبور'], ['Ziad Saab', 'زياد صعب'], ['Carla Rahme', 'كارلا رحمة'],
                ['Fadi Tannous', 'فادي طنوس'], ['Mira Bou Khalil', 'ميرا بو خليل'], ['Samir Hobeika', 'سمير هبيقة'],
                ['Joumana Azar', 'جمانة عازار'], ['Rami Karam', 'رامي كرم'], ['Tania Gemayel', 'تانيا الجميّل'],
                ['Pierre Eid', 'بيار عيد'], ['Dalia Hamdan', 'داليا حمدان'], ['Hadi Zein', 'هادي زين'],
                ['Reem Kassem', 'ريم قاسم'], ['Bassem Itani', 'باسم عيتاني'], ['Yara Salameh', 'يارا سلامة'],
                ['Tarek Fawaz', 'طارق فواز'], ['Lama Hariri', 'لمى حريري'], ['Jad Maalouf', 'جاد معلوف'],
                ['Nour Sayegh', 'نور صايغ'], ['Charbel Abou Jaoude', 'شربل أبو جودة'], ['Dima Ghanem', 'ديما غانم'],
                ['Hussein Jaber', 'حسين جابر'], ['Samar Merhi', 'سمر مرعي'], ['Ali Berro', 'علي برو'],
                ['Rola Younes', 'رولا يونس'], ['Marwan Sfeir', 'مروان صفير'], ['Aya Tabbara', 'آيا طبارة'],
                ['Toni Rizk', 'طوني رزق'], ['Hiba Dagher', 'هبة داغر'], ['Omar Mroueh', 'عمر مروة'],
                ['Zeina Chaaban', 'زينة شعبان'],
            ],
            'tenants' => [
                ['Lina Sabbagh', 'لينا صباغ'], ['Rabih Nakhle', 'ربيع نخلة'], ['Sandra Matar', 'ساندرا مطر'],
                ['Jihad Khatib', 'جهاد خطيب'], ['Michel Boutros', 'ميشال بطرس'], ['Salma Fares', 'سلمى فارس'],
            ],
            'concierges' => [['Hassan Mrad', 'حسن مراد'], ['Mahmoud Daaboul', 'محمود دعبول']],
            'responsible' => ['Salim Barakat', 'سليم بركات'],
            // Besides the main admin, from .env.
            'admins' => [['Maya Saab', 'مايا صعب'], ['Tarek Nassif', 'طارق ناصيف']],
        ];
    }

    private function makeUser(Role $role, string $english, string $arabic, ?string $locale): User
    {
        $user = new User([
            'name' => $locale === 'ar' ? $arabic : $english,
            'username' => Str::of($english)->lower()->replace(' ', '.')->toString(),
            'phone' => sprintf('03000%03d', ++$this->phoneCounter),
            'locale' => $locale,
            'password' => $this->password,
        ]);
        // Active accounts with DEMO_PASSWORD: no setup link, no forced change.
        $user->forceFill(['role' => $role, 'password_set_at' => now()])->save();

        return $user;
    }

    private function seedPeople(): void
    {
        $names = $this->names();

        // The main admin, from ADMIN_* in .env (the same seeder as production and demo:seed).
        Artisan::call('db:seed', ['--force' => true]);
        $this->admins[] = User::where('role', Role::Admin)->firstOrFail();

        foreach ($names['admins'] as $i => [$en, $ar]) {
            $this->admins[] = $this->makeUser(Role::Admin, $en, $ar, $i === 0 ? 'ar' : 'en');
        }

        // Half write in Arabic, half in English: each sees the app in that language.
        foreach ($names['clients'] as $i => [$en, $ar]) {
            $this->clients[] = $this->makeUser(Role::Client, $en, $ar, $i % 2 === 0 ? 'en' : 'ar');
        }
    }

    // -------------------------------------------------------------- properties

    /** @return list<array{name: string, region: Region, location: string, plot: string, floors: int, base: int, last: int, notes: string}> */
    private function buildingSpecs(): array
    {
        return [
            ['name' => 'Sahat Residence', 'region' => Region::Beirut, 'location' => 'Sioufi Street, Achrafieh, Beirut', 'plot' => '1245', 'floors' => 5, 'base' => 120, 'last' => 2,
                'notes' => 'Generator shared with the neighbouring building. Shared roof access.'],
            ['name' => 'Cedars Building', 'region' => Region::Baabda, 'location' => 'Hazmieh Main Road, Hazmieh', 'plot' => '3310', 'floors' => 4, 'base' => 135, 'last' => 2,
                'notes' => 'Entrance gate code changes every 6 months.'],
            ['name' => 'Marina Tower', 'region' => Region::Metn, 'location' => 'Waterfront Road, Jal el Dib', 'plot' => '872', 'floors' => 5, 'base' => 145, 'last' => 1,
                'notes' => 'Two elevators. Roof access only with the building keeper.'],
            ['name' => 'Rawda Heights', 'region' => Region::Aley, 'location' => 'Old Saida Road, Choueifat', 'plot' => '2210', 'floors' => 4, 'base' => 110, 'last' => 1,
                'notes' => 'Water pump room is in the basement, key at the office.'],
        ];
    }

    /** Standalone properties: [type, name, region, location, plot, section, block, area, owner client index]. */
    private function standaloneSpecs(): array
    {
        return [
            [PropertyType::Villa, 'Villa Faqra', Region::Keserwan, 'Faqra Club Road, Kfardebian', '512', '3', 'A', 420, 0, 'Keys with the guard at the club gate.'],
            [PropertyType::Villa, 'Villa Deir el Qamar', Region::Chouf, 'Old Souk Road, Deir el Qamar', '88', '7', 'B', 360, 1, 'Stone house with a garden and a well.'],
            [PropertyType::Chalet, 'Chalet Batroun Seaside', Region::Batroun, 'Corniche, Batroun', '1104', '2', 'C', 95, 2, 'Summer rental, cleaned between guests.'],
            [PropertyType::Commercial, 'Hamra Office', Region::Beirut, 'Hamra Main Street, Hamra, Beirut', '2301', '12', 'A', 140, 3, 'Second floor, own entrance from the side street.'],
            [PropertyType::Commercial, 'Dbayeh Showroom', Region::Metn, 'Dbayeh Highway, Dbayeh', '460', '4', 'D', 230, 4, 'Ground floor with a large display window.'],
        ];
    }

    private function seedProperties(): void
    {
        $owner = 0;

        foreach ($this->buildingSpecs() as $spec) {
            $building = Property::create([
                'type' => PropertyType::Building,
                'name' => $spec['name'],
                'region' => $spec['region'],
                'location' => $spec['location'],
                'cadastral_plot' => $spec['plot'],
                'cadastral_block' => 'B',
                'notes' => $spec['notes'],
            ]);
            $this->attachPhoto($building);
            $this->buildings[$spec['name']] = $building;

            for ($floor = 1; $floor <= $spec['floors']; $floor++) {
                $isLast = $floor === $spec['floors'];
                foreach (($isLast ? array_slice(['A', 'B'], 0, $spec['last']) : ['A', 'B']) as $k => $side) {
                    Property::create([
                        'type' => PropertyType::Apartment,
                        'building_id' => $building->id,
                        'owner_id' => $this->clients[$owner++ % 34]->id,
                        'name' => $floor.$side,
                        'cadastral_section' => (string) ($floor * 10 + $k + 1),
                        'floor' => $floor,
                        'area' => $isLast && $spec['last'] === 1 ? $spec['base'] + 95.5 : $spec['base'] + ($floor - 1) * 8 + $k * 18 + ($floor % 2 ? 0.5 : 0),
                    ]);
                }
            }
        }

        foreach ($this->standaloneSpecs() as [$type, $name, $region, $location, $plot, $section, $block, $area, $client, $notes]) {
            $property = Property::create([
                'type' => $type,
                'owner_id' => $this->clients[$client]->id,
                'name' => $name,
                'region' => $region,
                'location' => $location,
                'cadastral_plot' => $plot,
                'cadastral_section' => $section,
                'cadastral_block' => $block,
                'area' => $area,
                'notes' => $notes,
            ]);
            $this->attachPhoto($property);
        }
    }

    /**
     * A concierge and the responsible appointed by the company (one of the building's clients) on Sahat Residence and
     * Marina Tower; one owners' union responsible for two buildings, who sees the accounts of the first only.
     */
    private function seedContacts(): void
    {
        $names = $this->names()['concierges'];

        foreach (['Sahat Residence' => [0, '4A'], 'Marina Tower' => [1, '2B']] as $buildingName => [$i, $representedUnit]) {
            $concierge = $this->makeUser(Role::Concierge, $names[$i][0], $names[$i][1], $i === 0 ? 'en' : 'ar');
            $building = $this->buildings[$buildingName];

            $building->forceFill([
                'concierge_id' => $concierge->id,
                'representative_id' => $this->unit($buildingName, $representedUnit)->owner_id,
            ])->save();
        }

        $responsible = $this->makeUser(Role::UnionResponsible, ...[...$this->names()['responsible'], 'en']);
        foreach (['Sahat Residence' => true, 'Cedars Building' => false] as $buildingName => $seesAccounts) {
            $this->buildings[$buildingName]->forceFill([
                'union_responsible_id' => $responsible->id,
                'union_sees_accounts' => $seesAccounts,
            ])->save();
        }
    }

    private function unit(string $building, string $label): Property
    {
        return Property::query()->where('name', $label)->whereHas('building', fn ($q) => $q->where('name', $building))->firstOrFail();
    }

    private function standalone(string $name): Property
    {
        return Property::query()->where('name', $name)->whereNull('building_id')->firstOrFail();
    }

    private function client(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    // ------------------------------------------------------------------ photos

    private function photosFolder(): string
    {
        return (string) ($this->option('photos') ?: storage_path('app/demo-photos'));
    }

    /** @return list<string> */
    private function findPhotos(): array
    {
        $folder = $this->photosFolder();
        if (! is_dir($folder)) {
            return [];
        }

        $files = glob($folder.DIRECTORY_SEPARATOR.'*.{jpg,jpeg,png,webp,JPG,JPEG,PNG,WEBP}', GLOB_BRACE) ?: [];
        sort($files);

        return array_values($files);
    }

    /** The next photo, cycling through the folder; null when it has none. */
    private function nextPhoto(): ?string
    {
        return $this->photos === [] ? null : $this->photos[$this->photoCursor++ % count($this->photos)];
    }

    private function attachPhoto(Property $property): void
    {
        $file = $this->nextPhoto();
        if ($file === null) {
            return;
        }

        $property->photo_path = Storage::disk('public')->putFileAs('properties', new File($file), 'demo-'.$property->id.'.'.pathinfo($file, PATHINFO_EXTENSION));
        $property->save();
    }

    // ------------------------------------------------- buildings: expenses, announcements

    /** Monthly by-area expenses: [English, Arabic, day of month, USD for a 7-unit building]. */
    private const MONTHLY = [
        ['Generator diesel', 'مازوت المولّد', 6, 420],
        ['Elevator maintenance', 'صيانة المصعد', 12, 150],
        ['Stairs and lobby cleaning', 'تنظيف الدرج والمدخل', 20, 95],
        ['Common electricity', 'كهرباء المشتركات', 25, 230],
    ];

    /** Cedars Building and Rawda Heights are managed in Arabic: their titles and announcements are Arabic. */
    private function arabic(Property $building): bool
    {
        return in_array($building->name, ['Cedars Building', 'Rawda Heights'], true);
    }

    private function announcementsFor(string $building): array
    {
        // [days ago, title, body, photos: ['gallery' => n] or ['before' => n, 'after' => n]]
        return match ($building) {
            'Sahat Residence' => [
                [48, 'Annual meeting', 'The annual meeting is on Sunday at 6 pm in the lobby. We will go over the expenses of the year and the elevator renovation quote. Please attend or send a representative.', []],
                [27, 'Water tank cleaning', 'The water tank on the roof will be cleaned this Thursday from 9 am to 1 pm. Water will be cut during that time. Please store what you need.', ['gallery' => 2]],
                [11, 'Generator schedule changed', 'Starting this week the generator runs when the public electricity is off, 24 hours a day. Diesel consumption is higher, so expenses will reflect that.', []],
                [1, 'Elevator maintenance tomorrow', 'The elevator will be out of service tomorrow between 10 am and 12 noon for its monthly maintenance. Thank you for your understanding.', []],
            ],
            'Cedars Building' => [
                [52, 'باب المدخل الجديد', 'تم تغيير قفل باب المدخل. يستلم كل سكان شقة مفتاحين جديدين من مكتب الإدارة.', []],
                [30, 'تذكير بالمواقف', 'يرجى ترك الممر المشترك فارغاً، خاصة في الصباح. على الزوار الوقوف في الشارع.', []],
                [14, 'اجتماع السكان', 'يُعقد اجتماع السكان يوم الأحد الساعة السادسة مساءً في المدخل لمناقشة المصاريف وعرض عزل السطح.', []],
                [4, 'دهان الدرج', 'تم دهان الدرج هذا الأسبوع. تجدون الصور قبل وبعد. يرجى عدم ترك أي أغراض على الطبقات.', ['before' => 2, 'after' => 2]],
            ],
            'Marina Tower' => [
                [60, 'Welcome to the new building keeper', 'Please welcome Mr. Hassan, who joins us as building keeper. He is available from 7 am to 7 pm.', []],
                [35, 'Fire safety inspection', 'The civil defense inspection is scheduled for next month. Please keep the corridors free of storage.', []],
                [17, 'Elevator B slower than usual', 'The technician is aware that elevator B is slow and will visit during the monthly maintenance.', []],
                [9, 'Lobby floor repair: before and after', 'The loose tiles in the lobby were replaced. Here is how it looked before the work, and after.', ['before' => 2, 'after' => 2]],
                [3, 'Roof terrace open for residents', 'The roof terrace is open again after the cleaning. Please ask the building keeper for the key.', ['gallery' => 3]],
            ],
            default => [
                [58, 'ترحيب بالسكان', 'أهلاً بكم في بناية الروضة. للتواصل مع الإدارة يرجى الاتصال بالمكتب في أوقات الدوام.', []],
                [33, 'تنظيف خزان المياه', 'سيتم تنظيف خزان المياه يوم الخميس من التاسعة صباحاً حتى الواحدة ظهراً. ستنقطع المياه خلال هذه الفترة.', ['gallery' => 1]],
                [10, 'صيانة المصعد', 'سيتوقف المصعد عن العمل غداً بين العاشرة والثانية عشرة لإجراء الصيانة الشهرية.', []],
            ],
        };
    }

    private function seedBuildingLife(CarbonInterface $today): void
    {
        foreach ($this->buildings as $name => $building) {
            $units = $building->units()->orderBy('id')->get();
            $count = $units->count();
            $scale = 0.55 + 0.45 * $count / 7;
            $ar = $this->arabic($building);
            $hasConcierge = $building->concierge_id !== null;
            $offset = $building->id % 3;
            $events = [];

            $title = fn (string $en, string $arabic, ?CarbonInterface $month = null): string => $ar
                ? $arabic.($month ? ' – '.$month->copy()->locale('ar')->translatedFormat('F') : '')
                : $en.($month ? ' – '.$month->format('F') : '');

            for ($m = 11; $m >= 0; $m--) {
                $month = $today->copy()->startOfMonth()->subMonths($m);
                $winter = in_array((int) $month->format('n'), [12, 1, 2], true);

                $monthly = self::MONTHLY;
                if ($hasConcierge) {
                    $monthly[] = ['Building keeper salary', 'راتب حارس المبنى', 1, 430];
                }

                foreach ($monthly as [$en, $arabic, $day, $base]) {
                    $date = $month->copy()->day(min($day, $month->daysInMonth));
                    if ($date->gt($today)) {
                        continue;
                    }
                    $usd = round($base * $scale * (0.9 + mt_rand(0, 25) / 100) * ($winter && $day === 6 ? 1.3 : 1) / 5) * 5;
                    $events[] = ['date' => $date, 'type' => 'expense', 'title' => $title($en, $arabic, $month), 'cents' => (int) $usd * 100, 'notes' => null, 'shares' => null];
                }

                if ($m % 3 === $offset) {
                    $date = $month->copy()->day(14);
                    if ($date->lte($today)) {
                        $events[] = ['date' => $date, 'type' => 'expense', 'title' => $title('Pest control', 'مكافحة الحشرات', $month), 'cents' => (int) round(90 * $scale / 5) * 500, 'notes' => null, 'shares' => null];
                    }
                }
            }

            // One-off expenses split by area.
            foreach ([[10, 'Building insurance', 'تأمين المبنى', 700, 'Annual policy, receipt kept at the office.'], [7, 'Lobby repainting', 'دهان المدخل', 1200, null],
                [4, 'Water tank cleaning', 'تنظيف خزان المياه', 190, 'Full cleaning and disinfection, with certificate.'], [2, 'Fire extinguishers check', 'فحص طفايات الحريق', 140, null]] as [$ago, $en, $arabic, $usd, $notes]) {
                $date = $today->copy()->startOfMonth()->subMonths($ago - $offset % 2)->day(17);
                $events[] = ['date' => $date, 'type' => 'expense', 'title' => $title($en, $arabic), 'cents' => (int) round($usd * $scale / 5) * 500, 'notes' => $notes, 'shares' => null];
            }

            // Expenses typed by hand: only some apartments pay, each its own amount.
            $manual = [
                [9, 'Roof waterproofing', 'عزل السطح', [$count - 1 => 130000, $count - 2 => 95000, $count - 3 => 80000], 'Top floors only, 5-year guarantee.'],
                [5, 'Intercom repair', 'تصليح الإنتركوم', [0 => 6500, 1 => 6500, 2 => 8000, 3 => 4500], null],
                [2, 'Entrance door repair', 'تصليح باب المدخل', array_fill(0, $count, 5000), null],
            ];
            foreach ($manual as [$ago, $en, $arabic, $shares, $notes]) {
                $date = $today->copy()->startOfMonth()->subMonths($ago - $offset % 2)->day(9);
                $events[] = ['date' => $date, 'type' => 'expense', 'title' => $title($en, $arabic), 'cents' => array_sum($shares), 'notes' => $notes,
                    'shares' => collect($shares)->mapWithKeys(fn (int $cents, int $i): array => [$units[$i]->id => $cents])->all()];
            }

            foreach ($this->announcementsFor($name) as [$ago, $headline, $body, $photos]) {
                $events[] = ['date' => $today->copy()->subDays($ago), 'type' => 'announcement', 'title' => $headline, 'cents' => 0, 'notes' => $body, 'shares' => $photos];
            }

            usort($events, fn (array $a, array $b): int => $a['date'] <=> $b['date']);

            foreach ($events as $event) {
                Date::setTestNow($event['date']->copy()->setTime(9, 30));
                $recent = $event['date']->gte($today->copy()->subDays(45));

                if ($event['type'] === 'announcement') {
                    $announcement = Announcement::create([
                        'property_id' => $building->id,
                        'title' => $event['title'],
                        'body' => $event['notes'],
                        'announcement_date' => $event['date']->toDateString(),
                    ]);
                    $this->attachAnnouncementPhotos($announcement, $event['shares']);
                    NewAnnouncement::sendFor($announcement);

                    continue;
                }

                $expense = new Expense(['property_id' => $building->id]);
                $expense->fill([
                    'title' => $event['title'],
                    'amount_cents' => $event['cents'],
                    'split_mode' => $event['shares'] === null ? SplitMode::Area : SplitMode::Manual,
                    'expense_date' => $event['date']->toDateString(),
                    'notes' => $event['notes'],
                ])->save();
                $event['shares'] === null ? $expense->recalculateCharges() : $expense->chargeManually($event['shares']);

                if ($recent) {
                    NewExpense::sendFor($expense);
                }
            }

            Date::setTestNow();
        }
    }

    /** @param  array<string, int>  $photos  kind => how many */
    private function attachAnnouncementPhotos(Announcement $announcement, array $photos): void
    {
        $position = 0;

        foreach ($photos as $kind => $count) {
            for ($i = 0; $i < $count; $i++) {
                $file = $this->nextPhoto();
                if ($file === null) {
                    return;
                }
                $path = Storage::disk(AnnouncementPhoto::DISK)->putFile('announcements', new File($file));
                $announcement->photos()->create(['kind' => $kind, 'path' => $path, 'position' => ++$position]);
            }
        }
    }

    /** Personal announcements, each for one client, in that client's language. */
    private function seedPersonalAnnouncements(CarbonInterface $today): void
    {
        $items = [
            [0, 6, ['Your yearly contract renews soon', 'Your contract renews in a few weeks. We will charge the yearly fee on that date. Call the office if you want to change anything.'], ['ar' => ['عقدك السنوي يُجدَّد قريباً', 'يُجدَّد عقدك بعد أسابيع قليلة وسيُسجَّل الرسم السنوي في ذلك التاريخ. اتصل بالمكتب إذا أردت تعديل أي شيء.']]],
            [1, 12, ['Document needed for the municipality', 'Please send us a copy of your ID and the property deed so we can renew the municipality fees on your behalf.'], ['ar' => ['مستند مطلوب للبلدية', 'يرجى إرسال نسخة عن الهوية وسند الملكية لنجدد رسوم البلدية بالنيابة عنك.']]],
            [2, 20, ['Your chalet is ready for the season', 'The chalet was cleaned and checked. Here are photos of the work. Keys are with the office.'], ['ar' => ['الشاليه جاهز للموسم', 'تم تنظيف الشاليه وفحصه. تجدون صور العمل أدناه. المفاتيح في المكتب.']], ['gallery' => 3]],
            [3, 33, ['Rent collected this month', 'This month’s rent for your office was collected and is in your statement. Thank you.'], ['ar' => ['تم تحصيل إيجار هذا الشهر', 'تم تحصيل إيجار مكتبك لهذا الشهر وهو ظاهر في كشف الحساب. شكراً لك.']]],
            [5, 9, ['Quote for the balcony repair', 'The contractor’s quote for the balcony railing is ready. Please call us to approve it.'], ['ar' => ['عرض سعر لإصلاح الشرفة', 'أصبح عرض المقاول لإصلاح درابزين الشرفة جاهزاً. يرجى الاتصال بنا للموافقة عليه.']], ['before' => 1, 'after' => 1]],
            [7, 3, ['Statement ready', 'Your statement of account for the year is ready. You can ask us for a PDF copy.'], ['ar' => ['كشف الحساب جاهز', 'كشف حسابك السنوي جاهز. يمكنك طلب نسخة PDF منه.']]],
        ];

        foreach ($items as $item) {
            [$i, $ago, $en, $arabic] = $item;
            $photos = $item[4] ?? [];
            $client = $this->clients[$i];
            [$headline, $body] = $client->locale === 'ar' ? $arabic['ar'] : $en;

            Date::setTestNow($today->copy()->subDays($ago)->setTime(10, 15));
            $announcement = Announcement::create([
                'client_id' => $client->id,
                'title' => $headline,
                'body' => $body,
                'announcement_date' => $today->copy()->subDays($ago)->toDateString(),
            ]);
            $this->attachAnnouncementPhotos($announcement, $photos);
            NewAnnouncement::sendFor($announcement);
        }

        Date::setTestNow();
    }

    /** Villas, the chalet and the offices: expenses charged to their one owner. */
    private function seedStandaloneExpenses(CarbonInterface $today): void
    {
        $plan = [
            'Villa Faqra' => [[11, 'Garden maintenance', 18000], [9, 'Pool opening', 32000], [7, 'Garden maintenance', 18000], [5, 'Pool cleaning', 9500], [3, 'Garden maintenance', 18000], [1, 'Water heater repair', 26500]],
            'Villa Deir el Qamar' => [[10, 'Roof tiles repair', 54000], [8, 'Well pump service', 14000], [4, 'Garden maintenance', 12000], [2, 'Chimney cleaning', 8500]],
            'Chalet Batroun Seaside' => [[9, 'Spring deep cleaning', 12000], [6, 'Air conditioner service', 16500], [4, 'Cleaning between guests', 4500], [3, 'Cleaning between guests', 4500], [1, 'Terrace furniture repair', 21000]],
            'Hamra Office' => [[10, 'Air conditioner service', 15000], [7, 'Entrance painting', 28000], [3, 'Signboard light replacement', 7500]],
            'Dbayeh Showroom' => [[11, 'Window cleaning', 6000], [8, 'Alarm system service', 11000], [5, 'Window cleaning', 6000], [2, 'Shutter motor repair', 38000]],
        ];

        foreach ($plan as $name => $expenses) {
            $property = $this->standalone($name);

            foreach ($expenses as [$ago, $title, $cents]) {
                $date = $today->copy()->startOfMonth()->subMonths($ago)->day(8 + $ago);
                Date::setTestNow($date->copy()->setTime(10, 0));

                $expense = Expense::create([
                    'property_id' => $property->id, 'title' => $title, 'amount_cents' => $cents,
                    'split_mode' => SplitMode::Manual, 'expense_date' => $date->toDateString(),
                ]);
                $expense->chargeManually([$property->id => $cents]);

                if ($ago <= 1) {
                    NewExpense::sendFor($expense);
                }
            }
        }

        Date::setTestNow();
    }

    // --------------------------------------------------------------- contracts

    /**
     * Clients 0-11: yearly with a fee (renewing in 18, 6 and 27 days for the first three, 4 days overdue for the
     * fourth), 12-17: yearly without a fee, 18-29: one-time. The last ten clients have no contract yet.
     */
    private function seedContracts(CarbonInterface $today): void
    {
        $renewIn = [0 => 18, 1 => 6, 2 => 27, 3 => -4, 4 => 75, 5 => 110, 6 => 140, 7 => 190, 8 => 230, 9 => 270, 10 => 305, 11 => 335,
            12 => 45, 13 => 90, 14 => 160, 15 => 210, 16 => 260, 17 => 320];

        foreach ($renewIn as $i => $days) {
            $client = $this->clients[$i];
            $renews = $today->copy()->addDays($days);
            $start = $renews->copy()->subYear();
            $fee = $i < 12 ? [60000, 90000, 45000, 120000, 75000, 30000][$i % 6] : null;
            $feeProperty = $fee === null ? null : (Property::query()->where('owner_id', $client->id)->orderBy('building_id')->first());

            Date::setTestNow($start->copy()->setTime(9, 0));
            $contract = Contract::create([
                'client_id' => $client->id,
                'type' => ContractType::Yearly,
                'starts_on' => $start->toDateString(),
                'renews_on' => $renews->toDateString(),
                'yearly_fee_cents' => $fee,
                'fee_property_id' => $feeProperty?->id,
            ]);
            $contract->chargeFee($start);
        }

        for ($i = 18; $i < 30; $i++) {
            $start = $today->copy()->subDays(40 + ($i - 18) * 27);
            Date::setTestNow($start->copy()->setTime(9, 0));
            Contract::create(['client_id' => $this->clients[$i]->id, 'type' => ContractType::OneTime, 'starts_on' => $start->toDateString()]);
        }

        Date::setTestNow();
    }

    // ---------------------------------------------------------------- payments

    /**
     * Cash payments recorded by the three admins in turn, each with its receipt number. Where each property ends up:
     * settled (to the cent), a little owing (the last month or so), more owing, or overdue (nothing paid for
     * six months or more); one pays ahead.
     */
    private function seedPayments(CarbonInterface $today): void
    {
        $profiles = ['settled', 'settled', 'small', 'settled', 'mid', 'settled', 'overdue', 'small', 'settled', 'mid', 'settled'];
        $cutoffDays = ['settled' => 0, 'small' => 28, 'mid' => 80, 'overdue' => 205];
        $properties = Property::query()->chargeable()->orderBy('id')->get();

        foreach ($properties as $p => $property) {
            $profile = $profiles[$p % count($profiles)];
            $charges = DB::table('charges')->join('expenses', 'expenses.id', '=', 'charges.expense_id')
                ->where('charges.property_id', $property->id)->orderBy('expenses.expense_date')
                ->get(['expenses.expense_date as date', 'charges.amount_cents as cents'])
                ->map(fn ($row): array => [Date::parse($row->date, self::TZ)->startOfDay(), (int) $row->cents]);

            if ($charges->isEmpty()) {
                continue;
            }

            $cutoff = $today->copy()->subDays($cutoffDays[$profile]);
            $step = [1, 3, 2][$p % 3];
            $day = 5 + ($p * 7) % 20;
            $paid = 0;
            $payments = [];

            for ($m = 11; $m >= 0; $m--) {
                $date = $today->copy()->startOfMonth()->subMonths($m)->day($day);
                if ($date->gt($today) || $date->gt($cutoff) || $m % $step !== $p % $step) {
                    continue;
                }

                $due = $charges->filter(fn (array $c): bool => $c[0]->lte($date->copy()->subDays(3)))->sum(fn (array $c): int => $c[1]) - $paid;
                $amount = intdiv($due, 100) * 100;
                if ($amount < 1000) {
                    continue;
                }

                $payments[] = [$date, $amount, $step > 1 ? $date->copy()->startOfMonth()->subMonths($step) : null];
                $paid += $amount;
            }

            if ($profile === 'settled') {
                $total = $charges->sum(fn (array $c): int => $c[1]);
                $last = $charges->last()[0];
                $date = $today->copy()->subDays(mt_rand(0, 2));
                $date = $date->lt($last) ? $last->copy() : $date;
                $extra = $p === 22 ? 6000 : 0; // one client pays ahead
                if ($total + $extra > $paid) {
                    $payments[] = [$date, $total + $extra - $paid, null];
                }
            }

            foreach ($payments as $k => [$date, $amount, $from]) {
                $this->receipts[] = [$date, function () use ($property, $date, $amount, $from, $step, $k, $today): void {
                    $payment = Payment::create([
                        'property_id' => $property->id,
                        'amount_cents' => $amount,
                        'payment_date' => $date->toDateString(),
                        'method' => 'cash',
                        'description' => $from === null ? null : 'Common charges',
                        'period_from' => $from?->toDateString(),
                        'period_to' => $from?->copy()->addMonths($step - 1)->endOfMonth()->toDateString(),
                        'notes' => $k % 4 === 3 ? 'Paid in cash at the office' : null,
                    ]);

                    if ($date->gte($today->copy()->subDays(21))) {
                        PaymentRecorded::sendFor($payment);
                    }
                }];
            }
        }
    }

    /** Record every queued payment, oldest first, by the three admins in turn: the receipt numbers follow the dates. */
    private function recordReceipts(CarbonInterface $today): void
    {
        usort($this->receipts, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        foreach ($this->receipts as $n => [$date, $record]) {
            Auth::setUser($this->admins[$n % 3]);
            Date::setTestNow($date->copy()->setTime(11, 0));
            $record();
        }

        $this->receipts = [];
        Date::setTestNow();
        Auth::forgetUser();
    }

    // ------------------------------------------------------------------ leases

    /**
     * Six leases on six tenants: monthly, quarterly, every 6 months and yearly; rent changes in year 2; some
     * installments partly paid or overdue; the villa's lease renews in 25 days.
     */
    private function seedLeases(CarbonInterface $today): void
    {
        $names = $this->names()['tenants'];
        $month = $today->copy()->startOfMonth();

        // [tenant index, property, start, end, months between installments, rent per lease year (USD), unpaid, partial %, notes]
        $leases = [
            [0, $this->unit('Sahat Residence', '2B'), $month->copy()->subMonths(14), null, 1, [1 => 10800, 2 => 11760], 1, 50, 'Key handed over at signing. Parking spot 3.'],
            [1, $this->unit('Cedars Building', '3B'), $month->copy()->subMonths(9), null, 3, [1 => 14400, 2 => 15600], 0, null, 'Pays at the office, every quarter.'],
            [2, $this->unit('Marina Tower', '4A'), $month->copy()->subMonths(13), null, 6, [1 => 18000, 2 => 19800], 1, null, null],
            [3, $this->standalone('Hamra Office'), $month->copy()->subMonths(8), null, 1, [1 => 24000, 2 => 25200], 2, null, 'Shop sign installed by the tenant.'],
            [4, $this->standalone('Villa Faqra'), $today->copy()->addDays(25)->subYear()->addDay(), $today->copy()->addDays(25), 12, [1 => 36000], 0, null, 'Summer lease, furnished.'],
            [5, $this->standalone('Chalet Batroun Seaside'), $month->copy()->subMonths(3), $month->copy()->subMonths(3)->addYear()->subDay(), 6, [1 => 9600], 0, 60, 'Deposit kept by the office.'],
        ];

        foreach ($leases as [$t, $property, $start, $end, $frequency, $rentsUsd, $unpaid, $partial, $notes]) {
            $tenant = $this->makeUser(Role::Tenant, $names[$t][0], $names[$t][1], $t % 2 === 0 ? 'en' : 'ar');
            $end ??= $start->copy()->addYears(2)->subDay();
            $signed = $start->copy()->subDays(12);
            Date::setTestNow($signed->copy()->setTime(10, 0));

            $lease = Lease::create([
                'property_id' => $property->id,
                'tenant_id' => $tenant->id,
                'starts_on' => $start->toDateString(),
                'ends_on' => $end->toDateString(),
                'signed_on' => $signed->toDateString(),
                'renews_on' => $end->toDateString(),
                'frequency_months' => $frequency,
                'notes' => $notes,
            ]);
            $lease->saveRents(array_map(fn (int $usd): int => $usd * 100, $rentsUsd));
            $lease->generateInstallments();

            $this->payInstallments($lease, $today, $unpaid, $partial);
        }

        Date::setTestNow();
    }

    /**
     * Installments due so far are paid in full a few days after their due date, except the last $unpaid (not paid
     * at all, so overdue) and the one before them, which gets only $partial percent when it is given.
     */
    private function payInstallments(Lease $lease, CarbonInterface $today, int $unpaid, ?int $partial): void
    {
        $due = $lease->installments()->whereDate('due_on', '<=', $today->toDateString())->orderBy('sequence')->get();
        $paying = $due->take(max(0, $due->count() - $unpaid))->values();

        foreach ($paying as $i => $installment) {
            $isPartial = $partial !== null && $i === $paying->count() - 1;
            $amount = $isPartial ? (int) (intdiv($installment->amount_cents * $partial, 10000) * 100) : $installment->amount_cents;
            $date = $installment->due_on->copy()->addDays(mt_rand(0, 4));
            $date = $date->gt($today) ? $today->copy() : $date;

            $this->receipts[] = [$date, function () use ($lease, $installment, $amount, $date, $today): void {
                $payment = RentPayment::create([
                    'lease_id' => $lease->id,
                    'rent_installment_id' => $installment->id,
                    'amount_cents' => $amount,
                    'payment_date' => $date->toDateString(),
                    'method' => 'cash',
                ]);

                if ($date->gte($today->copy()->subDays(21))) {
                    PaymentRecorded::sendFor($payment);
                }
            }];
        }
    }

    // -------------------------------------------------------------- maintenance

    /** Requests at every stage, sent by clients, tenants, a concierge and both responsibles. */
    private function seedMaintenance(CarbonInterface $today): void
    {
        $sahat = $this->buildings['Sahat Residence'];
        $marina = $this->buildings['Marina Tower'];
        $villa = $this->standalone('Villa Faqra');
        $tenant = fn (string $unit): User => Lease::query()->where('property_id', $unit)->firstOrFail()->tenant;

        $sahatTenant = $tenant((string) $this->unit('Sahat Residence', '2B')->id);
        $cedarsTenant = $tenant((string) $this->unit('Cedars Building', '3B')->id);
        $marinaTenant = $tenant((string) $this->unit('Marina Tower', '4A')->id);
        $officeTenant = $tenant((string) $this->standalone('Hamra Office')->id);
        $sahatConcierge = $sahat->concierge;
        $marinaConcierge = $marina->concierge;
        $sahatRep = $sahat->representative;
        $cedars = $this->buildings['Cedars Building'];
        $cedarsOne = $this->unit('Cedars Building', '1A');
        $nadine = $this->clients[0];

        // [days ago, property, requester, category, priority, description, status, assigned to, cost cents, photos]
        $requests = [
            [0, $this->unit('Sahat Residence', '2B'), $sahatTenant, 'electrical', 'urgent', 'The breaker trips every time the water heater is on.', 'submitted', null, null, ['request']],
            [1, $cedarsOne, $cedarsOne->owner, 'sanitary', 'normal', 'A water stain is growing on the bathroom ceiling.', 'submitted', null, null, ['request', 'request']],
            [2, $marina, $marinaConcierge, 'electrical', 'normal', 'Two lights are out in the third floor corridor.', 'received', null, null, []],
            [4, $sahat, $sahatRep, 'fixing', 'low', 'The roof door does not lock properly.', 'received', null, null, []],
            [5, $cedars, $cedars->unionResponsible, 'fixing', 'normal', 'The entrance gate closes too fast.', 'assigned', 'Metal workshop, Bourj Hammoud', null, ['request']],
            [6, $this->unit('Cedars Building', '3B'), $cedarsTenant, 'sanitary', 'normal', 'The kitchen tap leaks and the cabinet under it is always wet.', 'assigned', 'Elias, plumber', null, ['request']],
            [8, $villa, $nadine, 'electrical', 'low', 'Two lights by the pool are out.', 'assigned', 'Georges, electrician', null, []],
            [12, $marina, $marinaConcierge, 'fixing', 'normal', 'Tiles in the lobby are loose and someone could trip.', 'in_progress', 'Mahmoud, tiler', 38000, ['request', 'before']],
            [15, $this->standalone('Hamra Office'), $officeTenant, 'other', 'normal', 'The door closer on the shop entrance is broken.', 'in_progress', 'Metal workshop, Bourj Hammoud', 6500, ['before']],
            [24, $sahat, $sahatRep, 'electrical', 'urgent', 'The generator does not start by itself when the electricity cuts.', 'completed', 'Generator Service Co.', 24000, ['request', 'before', 'after', 'after'], 'Generator repair'],
            [33, $this->unit('Marina Tower', '4A'), $marinaTenant, 'sanitary', 'normal', 'The water heater does not heat any more.', 'completed', 'Elias, plumber', 18000, ['before', 'after'], 'Water heater replacement'],
            [50, $villa, $nadine, 'fixing', 'low', 'The garden gate does not close all the way.', 'closed', 'Abu Ali', 12000, ['request', 'before', 'after'], 'Garden gate repair'],
            [70, $marina, $marinaConcierge, 'sanitary', 'urgent', 'The water pump makes a loud noise and the pressure is low.', 'closed', 'Pump Experts', 95000, ['before', 'before', 'after', 'after'], 'Water pump repair'],
        ];

        foreach ($requests as $row) {
            [$ago, $property, $requester, $category, $priority, $description, $status, $assignee, $cents, $photos] = $row;
            $date = $today->copy()->subDays($ago);
            Date::setTestNow($date->copy()->setTime(8, 40));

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
            NewMaintenanceRequest::sendFor($request);

            foreach ($photos as $position => $kind) {
                $file = $this->nextPhoto();
                if ($file !== null) {
                    $path = Storage::disk(MaintenancePhoto::DISK)->putFile(MaintenancePhoto::FOLDER, new File($file));
                    $request->photos()->create(['kind' => $kind, 'path' => $path, 'position' => $position + 1]);
                }
            }

            if ($status !== 'submitted') {
                Date::setTestNow($date->copy()->addDay()->min($today)->setTime(14, 0));
                $request->update(['status' => $status]);
                MaintenanceStatusChanged::sendFor($request);
            }

            // Finished work is charged: the building's by area, a unit's or a property's to its owner.
            if (isset($row[10])) {
                $expense = new Expense(['property_id' => $property->id]);
                $expense->fill([
                    'title' => $row[10],
                    'amount_cents' => $cents,
                    'split_mode' => $property->isBuilding() ? SplitMode::Area : SplitMode::Manual,
                    'expense_date' => $date->copy()->addDays(2)->min($today)->toDateString(),
                ])->save();
                $property->isBuilding() ? $expense->recalculateCharges() : $expense->chargeManually([$property->id => $cents]);
                NewExpense::sendFor($expense);
                $request->expense()->associate($expense)->save();
            }
        }

        Date::setTestNow();
    }

    // ----------------------------------------------------------------- services

    /** Services of every type: bills paid and charged, cleaning, pest control, renovation, marketing and legal work. */
    private function seedServices(CarbonInterface $today): void
    {
        $sahat = $this->buildings['Sahat Residence'];
        $marina = $this->buildings['Marina Tower'];
        $villa = $this->standalone('Villa Faqra');
        $chalet = $this->standalone('Chalet Batroun Seaside');
        $office = $this->standalone('Hamra Office');
        $unit = $this->unit('Sahat Residence', '2A');
        $newClient = fn (int $i): User => $this->clients[$i];

        // [for, sub-type, title, frequency, next date in days, usual cost, times done before, charged to the client, notes]
        $services = [
            [$villa, ServiceSubtype::Electrical, 'Yearly electrical check', ServiceFrequency::Yearly, 70, 18000, 1, true, 'Checks the board, the earthing and the pool pump.'],
            [$sahat, ServiceSubtype::Sanitary, 'Water pumps service', ServiceFrequency::Quarterly, 21, 22000, 3, false, null],
            [$marina, ServiceSubtype::Painting, 'Painting the entrance', ServiceFrequency::OneTime, null, 85000, 1, false, null],
            [$unit, ServiceSubtype::Tiling, 'New bathroom tiles', ServiceFrequency::OneTime, null, null, 0, false, 'Waiting for the client to choose the tiles.'],
            [$villa, ServiceSubtype::MunicipalityFees, null, ServiceFrequency::Yearly, 5, 42000, 1, true, 'Paid at the Kfardebian municipality, bring the owner’s ID copy.'],
            [$unit, ServiceSubtype::MunicipalityFees, null, ServiceFrequency::Yearly, -3, 26500, 1, true, null],
            [$unit, ServiceSubtype::Electricity, 'EDL bill', ServiceFrequency::Monthly, 12, 3800, 3, true, null],
            [$villa, ServiceSubtype::Telephone, 'Ogero line and internet', ServiceFrequency::Monthly, 20, 2500, 2, true, null],
            [$sahat, ServiceSubtype::GeneratorFuel, 'Generator subscription', ServiceFrequency::Monthly, 8, 36000, 3, false, null],
            [$marina, ServiceSubtype::CommonCharges, 'Common charges to the syndicate', ServiceFrequency::Quarterly, 34, 48000, 2, false, null],
            [$sahat, ServiceSubtype::Cleaning, 'Stairs and lobby', ServiceFrequency::Monthly, 2, 15000, 3, false, 'Every floor, and the windows of the lobby.'],
            [$marina, ServiceSubtype::Cleaning, null, ServiceFrequency::TwiceMonthly, 9, 12000, 2, false, null],
            [$sahat, ServiceSubtype::PestControl, null, ServiceFrequency::Quarterly, -6, 9000, 1, false, 'Garbage room and basement.'],
            [$chalet, ServiceSubtype::Laundry, 'Linen and towels', ServiceFrequency::OnRequest, null, null, 2, true, null],
            [$villa, ServiceSubtype::BuyingGoods, null, ServiceFrequency::OnRequest, null, null, 1, true, null],
            [$office, ServiceSubtype::Renting, 'Find a new tenant', ServiceFrequency::OneTime, null, null, 0, false, 'Photos taken, listed on two websites.'],
            [$newClient(34), ServiceSubtype::Selling, 'Selling the land in Batroun', ServiceFrequency::OneTime, null, null, 0, false, null],
            [$newClient(35), ServiceSubtype::Inheritance, null, ServiceFrequency::OneTime, 30, null, 0, false, 'Waiting for the court papers.'],
            [$newClient(36), ServiceSubtype::TransferOfOwnership, null, ServiceFrequency::OneTime, null, 150000, 1, false, 'Completed at the real estate registry.'],
            [$newClient(37), ServiceSubtype::Registration, 'Register the new apartment', ServiceFrequency::OneTime, 14, null, 0, false, null],
        ];

        foreach ($services as $i => [$for, $subtype, $title, $frequency, $inDays, $cost, $times, $charged, $notes]) {
            Date::setTestNow($today->copy()->subDays(110)->setTime(9, 0));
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
                $due = $next === null ? $today->copy()->subDays(14 * $k) : match ($frequency) {
                    ServiceFrequency::Monthly => $next->copy()->subMonthsNoOverflow($k),
                    ServiceFrequency::TwiceMonthly => $next->copy()->subDays(15 * $k),
                    ServiceFrequency::Quarterly => $next->copy()->subMonthsNoOverflow(3 * $k),
                    default => $next->copy()->subYearsNoOverflow($k),
                };

                if ($frequency !== ServiceFrequency::OnRequest) {
                    $service->planNext($due->toDateString());
                }
                Auth::setUser($this->admins[$k % 3]);
                Date::setTestNow($due->copy()->setTime(10, 30));
                $item = $service->record($service->openItem?->id, ['done_on' => $due->toDateString(), 'amount_cents' => $cost ?? 6400 + $k * 1500, 'notes' => null],
                    charge: $charged && $for instanceof Property && ! $for->isBuilding() ? $for : null);

                if ($item !== null) {
                    $this->attachPdf($item, $service->type->isPayment() ? 'receipt' : 'invoice', $due);
                }
            }

            Date::setTestNow();

            if ($next !== null) {
                $service->planNext($next->toDateString());
            } elseif ($frequency === ServiceFrequency::OneTime && $times === 0) {
                $service->planNext(null);
                $service->update(['status' => ServiceStatus::InProgress]);
            }

            if ($i === 3) {
                $service->update(['status' => ServiceStatus::Cancelled]);
            }
            if ($subtype === ServiceSubtype::Inheritance) {
                $this->attachPdf($service, 'family-register', $today);
            }
        }

        Auth::forgetUser();
    }

    // -------------------------------------------------------------- petty cash

    /** Cash given to the three admins, and their spendings: approved, rejected and waiting, each with its receipt. */
    private function seedPettyCash(CarbonInterface $today): void
    {
        [$marc, $maya, $tarek] = $this->admins;

        // [days ago, holder, given?, USD cents, description, approved? (null: waiting)]
        $entries = [
            [58, $maya, true, 50000, 'From the office safe', true],
            [52, $marc, true, 30000, null, true],
            [47, $tarek, true, 40000, 'For the field work this month', true],
            [44, $maya, false, 6450, 'Light bulbs for Sahat Residence', true],
            [38, $tarek, false, 15500, 'Hardware store: pipes and fittings', true],
            [31, $maya, false, 12800, 'Cleaning products', true],
            [26, $marc, false, 4200, 'Copies of the Marina Tower keys', true],
            [22, $tarek, false, 9000, 'Fuel for the generator, emergency', true],
            [19, $maya, true, 25000, 'Second payment', true],
            [15, $tarek, false, 7300, 'Taxi and parking', false],
            [9, $maya, false, 9900, 'Lunch for the painters', false],
            [5, $marc, false, 3575, 'Stamps for the municipality papers', null],
            [2, $tarek, false, 11800, 'Padlock and chain for the generator room', null],
            [0, $maya, false, 5200, 'Printing of the annual meeting notices', null],
        ];

        foreach ($entries as [$ago, $holder, $given, $cents, $description, $approved]) {
            $date = $today->copy()->subDays($ago);
            Date::setTestNow($date->copy()->setTime(13, 15));

            $entry = PettyCashEntry::create([
                'holder_id' => $holder->id,
                'kind' => $given ? PettyCashEntry::GIVEN : PettyCashEntry::SPENT,
                'amount_cents' => $cents,
                'entry_date' => $date->toDateString(),
                'description' => $description,
                'recorded_by_id' => $given ? $marc->id : $holder->id,
            ]);

            if ($given) {
                continue;
            }

            Auth::setUser($holder);
            $this->attachPdf($entry, 'receipt', $date);
            if (($photo = $this->nextPhoto()) !== null) {
                $this->storeFile($entry, (string) file_get_contents($photo), 'receipt-photo.'.pathinfo($photo, PATHINFO_EXTENSION), mime_content_type($photo) ?: 'image/jpeg');
            }

            if ($approved === null) {
                PettyCashAwaitingApproval::sendFor($entry);
            } else {
                Date::setTestNow($date->copy()->addDay()->min($today)->setTime(9, 0));
                $entry->decide($holder->is($marc) ? $maya : $marc, $entry->version(), $approved ? null : 'Please use the company account for this.');
            }
        }

        Date::setTestNow();
        Auth::forgetUser();
    }

    /** Signed contracts for the yearly clients and signed leases for every lease. */
    private function seedDocuments(CarbonInterface $today): void
    {
        foreach (Contract::query()->where('type', ContractType::Yearly)->limit(8)->get() as $contract) {
            $this->attachPdf($contract, 'signed-contract', $contract->starts_on);
        }

        foreach (Lease::query()->get() as $lease) {
            $this->attachPdf($lease, 'signed-lease', $lease->starts_on);
        }
    }

    /** A one-page PDF that only says what it stands for. */
    private function attachPdf(Service|ServiceItem|PettyCashEntry|Contract|Lease $record, string $name, CarbonInterface $date): void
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

        $this->storeFile($record, $pdf, $name.'-'.$date->format('Y-m').'.pdf', 'application/pdf');
    }

    private function storeFile(Service|ServiceItem|PettyCashEntry|Contract|Lease $record, string $contents, string $name, string $mime): void
    {
        $path = Attachment::FOLDER.'/'.Str::random(40).'.'.pathinfo($name, PATHINFO_EXTENSION);
        Storage::disk(Attachment::DISK)->put($path, $contents);

        $record->attachments()->create(['path' => $path, 'name' => $name, 'mime' => $mime, 'size' => strlen($contents), 'uploaded_by_id' => Auth::id()]);
    }

    // ------------------------------------------------------------------ output

    /** Everyone's notifications are read, except their three newest: the bell shows a small number. */
    private function markNotificationsRead(): void
    {
        foreach (User::query()->pluck('id') as $id) {
            $keep = DB::table('notifications')->where('notifiable_type', (new User)->getMorphClass())->where('notifiable_id', $id)
                ->orderByDesc('created_at')->orderByDesc('id')->limit(3)->pluck('id');

            DB::table('notifications')->where('notifiable_type', (new User)->getMorphClass())->where('notifiable_id', $id)
                ->whereNotIn('id', $keep)->whereNull('read_at')->update(['read_at' => now()]);
        }
    }

    /** DEMO_OWNER_PHONE goes to the first client who owes in all and uses the app in English (their WhatsApp texts too). */
    private function givePhoneToClientWhoOwes(): void
    {
        $phone = config('building.demo.owner_phone');
        if (blank($phone)) {
            return;
        }

        foreach ($this->clients as $client) {
            if ($client->locale === 'en' && $this->owedBy($client) > 0) {
                $client->update(['phone' => $phone]);
                $this->phoneClient = $client;

                return;
            }
        }
    }

    /** The client's balance, all their properties together. */
    private function owedBy(User $client): int
    {
        return (int) $client->properties()->get()->sum(fn (Property $property): int => $property->balanceCents());
    }

    private function printLogins(): void
    {
        $lease = Lease::query()->with('tenant')->orderBy('id')->first();
        $building = $this->buildings['Sahat Residence']->fresh(['concierge', 'representative', 'unionResponsible']);

        $rows = [
            ['Main admin (ADMIN_* in .env)', $this->admins[0], '/admin', '(ADMIN_PASSWORD)'],
            ...($this->phoneClient ? [['Client who owes '.Money::format($this->owedBy($this->phoneClient)).' (DEMO_OWNER_PHONE)', $this->phoneClient, '/my']] : []),
            ['Client (2 properties)', $this->clients[0], '/my'],
            ['Client, building responsible appointed by the company', $building->representative, '/my'],
            ['Tenant', $lease->tenant, '/rent'],
            ['Building keeper', $building->concierge, '/building'],
            ['Building responsible, owners\' union', $building->unionResponsible, '/building'],
        ];

        $this->table(['Role', 'Name', 'Username', 'Phone', 'Password', 'Opens'], array_map(fn (array $row): array => [
            $row[0], $row[1]->name, $row[1]->username, $row[1]->phone, $row[3] ?? $this->password, $row[2],
        ], $rows));
        $this->line('Every other account (clients, tenants, concierges, the other admins) uses the same password, and a fake phone number (03 000 NNN).');
    }
}
