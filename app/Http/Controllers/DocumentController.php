<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Property;
use App\Models\RentPayment;
use App\Models\User;
use App\Pdf\Documents;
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
 */
class DocumentController extends Controller
{
    public function __construct(private Documents $documents) {}

    public function receipt(Payment $payment): Response
    {
        Gate::authorize('view', $payment);

        return $this->pdf($this->documents->receipt($payment), $payment->receiptFileName(), download: true);
    }

    public function rentReceipt(RentPayment $rentPayment): Response
    {
        Gate::authorize('view', $rentPayment);

        return $this->pdf($this->documents->rentReceipt($rentPayment), $rentPayment->receiptFileName(), download: true);
    }

    public function propertyStatement(Request $request, Property $property): Response
    {
        abort_if($property->isBuilding(), 404);
        Gate::authorize('view', $property);

        return $this->propertyStatementPdf($request, $property, download: true);
    }

    public function clientStatement(Request $request, User $client): Response
    {
        Gate::authorize('viewStatement', $client);

        return $this->clientStatementPdf($request, $client, download: true);
    }

    public function sharedReceipt(Payment $payment): Response
    {
        return $this->pdf($this->documents->receipt($payment), $payment->receiptFileName(), download: false);
    }

    public function sharedRentReceipt(RentPayment $rentPayment): Response
    {
        return $this->pdf($this->documents->rentReceipt($rentPayment), $rentPayment->receiptFileName(), download: false);
    }

    public function sharedPropertyStatement(Request $request, Property $property): Response
    {
        abort_if($property->isBuilding(), 404);

        return $this->propertyStatementPdf($request, $property, download: false);
    }

    public function sharedClientStatement(Request $request, User $client): Response
    {
        abort_unless($client->isClient(), 404);

        return $this->clientStatementPdf($request, $client, download: false);
    }

    private function propertyStatementPdf(Request $request, Property $property, bool $download): Response
    {
        [$from, $to] = $this->period($request, $property);
        $statement = Statement::forProperty($property, $from, $to);

        return $this->pdf($this->documents->statement($statement), $statement->fileName(), $download);
    }

    private function clientStatementPdf(Request $request, User $client, bool $download): Response
    {
        [$from, $to] = $this->period($request, $client);
        $statement = Statement::forClient($client, $from, $to);

        return $this->pdf($this->documents->statement($statement), $statement->fileName(), $download);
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
