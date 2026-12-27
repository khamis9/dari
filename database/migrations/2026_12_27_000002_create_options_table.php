<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The lists of options move from the code to the database, each option with an English and an Arabic name.
 *
 * An option's value is the code records already hold ("caring.cleaning", "beirut"), so those records are not
 * touched. Cadastral areas and neighborhoods were typed as text: each different text becomes an option named
 * exactly so, and the property holds its code instead.
 *
 * Portable queries only: the same on SQLite (local, tests) and MySQL (production).
 */
return new class extends Migration
{
    private const TYPED = ['cadastral_area', 'neighborhood'];

    public function up(): void
    {
        Schema::create('options', function (Blueprint $table) {
            $table->id();
            $table->string('list', 30); // App\Enums\OptionList
            $table->string('value', 30); // what records hold
            $table->string('parent', 20)->nullable(); // a sub-type's service type
            $table->string('group', 20)->nullable(); // a region's governorate
            // One of the two is null only for an area or neighborhood typed before the lists existed.
            $table->string('name_en')->nullable();
            $table->string('name_ar')->nullable();
            // Property types only: the name of the home filter, and where the type can be used.
            $table->string('plural_en')->nullable();
            $table->string('plural_ar')->nullable();
            $table->boolean('for_standalone')->default(false);
            $table->boolean('for_units')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->timestamp('hidden_at')->nullable();
            $table->timestamps();

            $table->unique(['list', 'value']);
        });

        foreach ($this->lists() as $list => $rows) {
            $this->insert($list, array_map(fn (array $row): array => match ($list) {
                'service_subtype' => ['value' => $row[0], 'name_en' => $row[1], 'name_ar' => $row[2], 'parent' => Str::before($row[0], '.')],
                'region' => ['value' => $row[0], 'name_en' => $row[1], 'name_ar' => $row[2], 'group' => $row[3]],
                'property_type' => [
                    'value' => $row[0], 'name_en' => $row[1], 'name_ar' => $row[2], 'plural_en' => $row[3], 'plural_ar' => $row[4],
                    'for_standalone' => true, 'for_units' => in_array($row[0], ['apartment', 'commercial'], true),
                ],
                default => ['value' => $row[0], 'name_en' => $row[1], 'name_ar' => $row[2]],
            }, $rows));
        }

        foreach (self::TYPED as $column) {
            $this->moveTyped($column);
        }
    }

    public function down(): void
    {
        $this->refuseWhenAddedOptionsAreUsed();

        foreach (self::TYPED as $column) {
            foreach (DB::table('options')->where('list', $column)->get() as $option) {
                DB::table('properties')->where($column, $option->value)->update([$column => $option->name_ar ?? $option->name_en]);
            }
        }

        Schema::drop('options');
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function insert(string $list, array $rows): void
    {
        $blank = [
            'parent' => null, 'group' => null, 'plural_en' => null, 'plural_ar' => null,
            'for_standalone' => false, 'for_units' => false, 'hidden_at' => null,
            'created_at' => now(), 'updated_at' => now(),
        ];

        $records = [];
        foreach ($rows as $position => $row) {
            $records[] = ['list' => $list, 'position' => $position + 1, ...$blank, ...$row];
        }

        foreach (array_chunk($records, 50) as $chunk) {
            DB::table('options')->insert($chunk);
        }
    }

    /** Each different text of $column becomes an option, in alphabetical order, and its properties point to it. */
    private function moveTyped(string $column): void
    {
        // Compared in PHP: MySQL would take "Badaro" and "badaro" for the same text.
        $typed = [];
        DB::table('properties')->whereNotNull($column)->where($column, '!=', '')->orderBy('id')
            ->select('id', $column)->get()
            ->each(function (object $property) use (&$typed, $column): void {
                $typed[(string) $property->{$column}][] = $property->id;
            });

        uksort($typed, fn (int|string $a, int|string $b): int => strcmp(mb_strtolower((string) $a), mb_strtolower((string) $b)) ?: strcmp((string) $a, (string) $b));

        $rows = [];
        foreach ($typed as $name => $ids) {
            $name = (string) $name;
            $arabic = preg_match('/\p{Arabic}/u', $name) === 1;
            $value = 'x'.Str::lower(Str::random(8));

            $rows[] = ['value' => $value, 'name_en' => $arabic ? null : $name, 'name_ar' => $arabic ? $name : null];

            foreach (array_chunk($ids, 200) as $chunk) {
                DB::table('properties')->whereIn('id', $chunk)->update([$column => $value]);
            }
        }

        $this->insert($column, $rows);
    }

    /** The code from before only knows the options it came with: rolling back would leave records it cannot read. */
    private function refuseWhenAddedOptionsAreUsed(): void
    {
        $known = array_map(fn (array $rows): array => array_column($rows, 0), $this->lists());

        $used = DB::table('properties')->whereNotIn('type', ['building', ...$known['property_type']])->exists()
            || DB::table('properties')->whereNotNull('region')->whereNotIn('region', $known['region'])->exists()
            || DB::table('services')->whereNotIn('subtype', $known['service_subtype'])->exists()
            || DB::table('maintenance_requests')->whereNotIn('category', $known['maintenance_category'])->exists();

        if ($used) {
            throw new RuntimeException('Some records use options that were added in the app. Give them one of the original options before rolling back.');
        }
    }

    /**
     * The lists as they were in the code: value, English name, Arabic name (then a region's governorate, or a
     * property type's plurals).
     *
     * @return array<string, list<list<string>>>
     */
    private function lists(): array
    {
        return [
            'service_type' => [
                ['maintenance', 'Maintenance', 'الصيانة'],
                ['renovation', 'Renovation', 'ترميم'],
                ['follow_up', 'Follow-up', 'متابعة معاملات'],
                ['caring', 'Caring', 'عناية'],
                ['marketing', 'Marketing', 'تسويق'],
                ['legal', 'Legal', 'قانوني'],
            ],
            'service_subtype' => [
                ['maintenance.electrical', 'Electrical', 'كهرباء'],
                ['maintenance.sanitary', 'Sanitary', 'أدوات صحية'],
                ['maintenance.fixing', 'Fixing', 'تصليح'],
                ['maintenance.other', 'Other', 'أخرى'],
                ['renovation.outside', 'Outside', 'خارجي'],
                ['renovation.inside', 'Inside', 'داخلي'],
                ['renovation.painting', 'Painting', 'دهان'],
                ['renovation.tiling', 'Tiling', 'بلاط'],
                ['renovation.other', 'Other', 'أخرى'],
                ['follow_up.municipality', 'Municipality fees', 'رسوم البلدية'],
                ['follow_up.telephone', 'Telephone', 'هاتف'],
                ['follow_up.electricity', 'Electricity', 'كهرباء'],
                ['follow_up.common_charges', 'Common charges', 'مصاريف مشتركة'],
                ['follow_up.generator_fuel', 'Generator fuel', 'مازوت المولّد'],
                ['follow_up.other', 'Other', 'أخرى'],
                ['caring.cleaning', 'Cleaning', 'تنظيف'],
                ['caring.pest_control', 'Pest control', 'مكافحة الحشرات'],
                ['caring.laundry', 'Laundry', 'غسيل'],
                ['caring.buying_goods', 'Buying goods', 'شراء أغراض'],
                ['caring.other', 'Other', 'أخرى'],
                ['marketing.buying', 'Buying', 'شراء'],
                ['marketing.selling', 'Selling', 'بيع'],
                ['marketing.renting', 'Renting', 'تأجير'],
                ['marketing.collecting_rent', 'Collecting rent', 'تحصيل الإيجار'],
                ['marketing.campaigns', 'Campaigns', 'حملات إعلانية'],
                ['marketing.other', 'Other', 'أخرى'],
                ['legal.inheritance', 'Inheritance', 'حصر إرث'],
                ['legal.transfer_of_ownership', 'Transfer of ownership', 'نقل ملكية'],
                ['legal.registration', 'Registration', 'تسجيل'],
                ['legal.other', 'Other', 'أخرى'],
            ],
            'maintenance_category' => [
                ['electrical', 'Electrical', 'كهرباء'],
                ['sanitary', 'Sanitary', 'أدوات صحية'],
                ['fixing', 'Fixing', 'تصليح'],
                ['other', 'Other', 'أخرى'],
            ],
            'property_type' => [
                ['apartment', 'Apartment', 'الشقة', 'Apartments', 'الشقق'],
                ['chalet', 'Chalet', 'شاليه', 'Chalets', 'شاليهات'],
                ['villa', 'Villa', 'فيلا', 'Villas', 'فلل'],
                ['commercial', 'Commercial', 'تجاري', 'Commercial', 'تجاري'],
            ],
            'region' => [
                ['beirut', 'Beirut', 'بيروت', 'beirut'],
                ['baabda', 'Baabda', 'بعبدا', 'mount_lebanon'],
                ['aley', 'Aley', 'عاليه', 'mount_lebanon'],
                ['chouf', 'Chouf', 'الشوف', 'mount_lebanon'],
                ['metn', 'Metn', 'المتن', 'mount_lebanon'],
                ['keserwan', 'Keserwan', 'كسروان', 'mount_lebanon'],
                ['jbeil', 'Jbeil', 'جبيل', 'mount_lebanon'],
                ['tripoli', 'Tripoli', 'طرابلس', 'north'],
                ['koura', 'Koura', 'الكورة', 'north'],
                ['zgharta', 'Zgharta', 'زغرتا', 'north'],
                ['bsharri', 'Bsharri', 'بشري', 'north'],
                ['batroun', 'Batroun', 'البترون', 'north'],
                ['minieh_danniyeh', 'Minieh-Danniyeh', 'المنية-الضنية', 'north'],
                ['akkar', 'Akkar', 'عكار', 'akkar'],
                ['baalbek', 'Baalbek', 'بعلبك', 'baalbek_hermel'],
                ['hermel', 'Hermel', 'الهرمل', 'baalbek_hermel'],
                ['zahle', 'Zahle', 'زحلة', 'beqaa'],
                ['west_beqaa', 'West Beqaa', 'البقاع الغربي', 'beqaa'],
                ['rashaya', 'Rashaya', 'راشيا', 'beqaa'],
                ['saida', 'Saida', 'صيدا', 'south'],
                ['jezzine', 'Jezzine', 'جزين', 'south'],
                ['tyre', 'Tyre', 'صور', 'south'],
                ['nabatieh', 'Nabatieh', 'النبطية', 'nabatieh'],
                ['marjeyoun', 'Marjeyoun', 'مرجعيون', 'nabatieh'],
                ['hasbaya', 'Hasbaya', 'حاصبيا', 'nabatieh'],
                ['bint_jbeil', 'Bint Jbeil', 'بنت جبيل', 'nabatieh'],
            ],
            'maintenance_status' => [
                ['submitted', 'Submitted', 'مُرسَل'],
                ['received', 'Received', 'تم الاستلام'],
                ['assigned', 'Assigned', 'تم التكليف'],
                ['in_progress', 'In progress', 'قيد التنفيذ'],
                ['completed', 'Completed', 'مكتمل'],
                ['closed', 'Closed', 'مغلق'],
            ],
            'service_status' => [
                ['planned', 'Planned', 'مخطَّط لها'],
                ['in_progress', 'In progress', 'قيد التنفيذ'],
                ['completed', 'Completed', 'مكتملة'],
                ['cancelled', 'Cancelled', 'ملغاة'],
            ],
            'petty_cash_status' => [
                ['pending', 'Awaiting approval', 'بانتظار الموافقة'],
                ['approved', 'Approved', 'تمّت الموافقة'],
                ['rejected', 'Rejected', 'مرفوض'],
            ],
            'rent_status' => [
                ['upcoming', 'Upcoming', 'قادم'],
                ['due_soon', 'Due soon', 'يستحق قريبًا'],
                ['partial', 'Partly paid', 'مدفوع جزئيًا'],
                ['overdue', 'Overdue', 'متأخر'],
                ['paid', 'Paid', 'مدفوع'],
            ],
            'lease_status' => [
                ['upcoming', 'Starts later', 'يبدأ لاحقًا'],
                ['active', 'Active', 'فعّال'],
                ['renewal_due', 'Renewal due', 'التجديد مستحق'],
                ['renewed', 'Renewed', 'تم التجديد'],
                ['ended', 'Ended', 'منتهٍ'],
            ],
            'service_frequency' => [
                ['one_time', 'One-time', 'لمرة واحدة'],
                ['weekly', 'Weekly', 'أسبوعيًا'],
                ['twice_monthly', 'Twice a month', 'مرتان في الشهر'],
                ['monthly', 'Monthly', 'شهريًا'],
                ['quarterly', 'Quarterly', 'كل ثلاثة أشهر'],
                ['yearly', 'Yearly', 'سنوي'],
                ['on_request', 'On request', 'عند الطلب'],
            ],
            'rent_frequency' => [
                ['1', 'Every month', 'كل شهر'],
                ['3', 'Every 3 months', 'كل 3 أشهر'],
                ['6', 'Every 6 months', 'كل 6 أشهر'],
                ['12', 'Every 12 months', 'كل 12 أشهر'],
            ],
            'contract_type' => [
                ['yearly', 'Yearly contract', 'عقد سنوي'],
                ['one_time', 'One-time', 'لمرة واحدة'],
            ],
        ];
    }
};
