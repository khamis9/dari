<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Property;
use App\Models\RentPayment;
use App\Models\User;
use App\Pdf\Documents;
use App\Support\Locales;
use App\Support\Statement;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Receipt vouchers and account statements as PDF files.
 * - For the logged-in user: the admin opens any; a client or a tenant only their own (anyone else's is a 404).
 *   Downloaded as a file.
 * - Shared on WhatsApp: a signed link that expires (config building.documents.link_days), for whoever
 *   receives it, without logging in. Shown in the browser.
 * - In one language, ?lang=en|ar: by default the app's, and for a shared link the receiver's. ?print=1 shows
 *   the logged-in user's in the browser, to print.
 */
class DocumentController extends Controller
{
    public function __construct(private Documents $documents) {}

    public function receipt(Request $request, Payment $payment): Response
    {
        Gate::authorize('view', $payment);

        return $this->pdf($this->documents->receipt($payment, $this->locale($request)), $payment->receiptFileName(), $this->downloads($request));
    }

    public function rentReceipt(Request $request, RentPayment $rentPayment): Response
    {
        Gate::authorize('view', $rentPayment);

        return $this->pdf($this->documents->rentReceipt($rentPayment, $this->locale($request)), $rentPayment->receiptFileName(), $this->downloads($request));
    }

    public function propertyStatement(Request $request, Property $property): Response
    {
        abort_if($property->isBuilding(), 404);
        Gate::authorize('view', $property);

        return $this->propertyStatementPdf($request, $property, $this->locale($request), $this->downloads($request));
    }

    public function clientStatement(Request $request, User $client): Response
    {
        Gate::authorize('viewStatement', $client);

        return $this->clientStatementPdf($request, $client, $this->locale($request), $this->downloads($request));
    }

    public function sharedReceipt(Request $request, Payment $payment): Response
    {
        $locale = $this->locale($request, $payment->property->owner);

        return $this->pdf($this->documents->receipt($payment, $locale), $payment->receiptFileName(), download: false);
    }

    public function sharedRentReceipt(Request $request, RentPayment $rentPayment): Response
    {
        $locale = $this->locale($request, $rentPayment->lease->tenant);

        return $this->pdf($this->documents->rentReceipt($rentPayment, $locale), $rentPayment->receiptFileName(), download: false);
    }

    public function sharedPropertyStatement(Request $request, Property $property): Response
    {
        abort_if($property->isBuilding(), 404);

        return $this->propertyStatementPdf($request, $property, $this->locale($request, $property->owner), download: false);
    }

    public function sharedClientStatement(Request $request, User $client): Response
    {
        abort_unless($client->isClient(), 404);

        return $this->clientStatementPdf($request, $client, $this->locale($request, $client), download: false);
    }

    private function propertyStatementPdf(Request $request, Property $property, string $locale, bool $download): Response
    {
        [$from, $to] = $this->period($request, $property);
        $statement = Statement::forProperty($property, $from, $to);

        return $this->pdf($this->documents->statement($statement, $locale), $statement->fileName(), $download);
    }

    private function clientStatementPdf(Request $request, User $client, string $locale, bool $download): Response
    {
        [$from, $to] = $this->period($request, $client);
        $statement = Statement::forClient($client, $from, $to);

        return $this->pdf($this->documents->statement($statement, $locale), $statement->fileName(), $download);
    }

    /**
     * The statement's period from ?from=&to= (Y-m-d), by default Statement::defaultPeriod().
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function period(Request $request, Property|User $subject): array
    {
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'to' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:2100-12-31', 'after_or_equal:from'],
        ]);

        [$defaultFrom, $defaultTo] = Statement::defaultPeriod($subject);

        return [
            $request->filled('from') ? CarbonImmutable::createFromFormat('!Y-m-d', $request->string('from')->value()) : $defaultFrom,
            $request->filled('to') ? CarbonImmutable::createFromFormat('!Y-m-d', $request->string('to')->value()) : $defaultTo,
        ];
    }

    /** The language asked for, else the receiver's (shared links), else the app's. */
    private function locale(Request $request, ?User $receiver = null): string
    {
        $asked = $request->query('lang');

        return Locales::isSupported($asked) ? $asked : ($receiver?->preferredLocale() ?? app()->getLocale());
    }

    private function downloads(Request $request): bool
    {
        return ! $request->boolean('print');
    }

    private function pdf(string $content, string $fileName, bool $download): Response
    {
        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($download ? 'attachment' : 'inline').'; filename="'.$fileName.'"',
            // Money documents: never kept by a proxy or CDN.
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
