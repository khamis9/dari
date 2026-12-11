<?php

namespace App\Notifications;

use App\Models\Contract;
use App\Support\Locales;
use App\Support\Money;
use Illuminate\Support\Carbon;

/**
 * A yearly contract renews soon: sent once per renewal date, Contract::DUE_WITHIN_DAYS days before
 * (notifications:contract-renewals), with the date and the yearly fee if there is one.
 */
class ContractRenewal extends ClientNotification
{
    public function __construct(public string $renewsOn, public ?int $feeCents) {}

    public static function for(Contract $contract): self
    {
        return new self($contract->renews_on->toDateString(), $contract->hasFee() ? $contract->yearly_fee_cents : null);
    }

    public function kind(): string
    {
        return 'renewal';
    }

    public function params(): array
    {
        return array_filter(['date' => $this->renewsOn, 'cents' => $this->feeCents], fn (mixed $value): bool => $value !== null);
    }

    public static function render(array $params): string
    {
        $date = Carbon::parse((string) ($params['date'] ?? 'today'))
            ->settings(['locale' => Locales::dateLocale(app()->getLocale())])
            ->translatedFormat('j F Y');

        return isset($params['cents'])
            ? __('notification-texts.renewal_fee', ['date' => $date, 'amount' => Money::format((int) $params['cents'])])
            : __('notification-texts.renewal', ['date' => $date]);
    }

    protected function pushTitle(): string
    {
        return __('notification-texts.renewal_title');
    }

    public function url(): string
    {
        return route('client.home', [], false);
    }
}
