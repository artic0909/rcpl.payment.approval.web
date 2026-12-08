<?php

namespace App\Exports;

use App\Models\PaymentApproval;

class PendingPaymentRequestsExport extends BasePaymentRequestsExport
{
    public function query()
    {
        $query = PaymentApproval::with('user')
            ->where('status', 'pending');

        return $this->applyFilters($query);
    }

    protected function amountColumn(): string
    {
        return 'C';
    }

    public function headings(): array
    {
        return [
            'Date',
            'Vendor Details',
            'Amount',
            'Site Name',
            'Request For',
            'Item Description',
            'Staff Name',
            'Staff Code',
        ];
    }

    public function map($request): array
    {
        return [
            $this->formatDate($request),
            $this->formatVendorDetails($request),
            (float) ($request->amount ?? 0),
            $request->site_name ?? 'N/A',
            $this->formatRequestFor($request),
            $request->item_description ?? 'N/A',
            $request->user->name ?? 'N/A',
            $request->user->staff_code ?? 'N/A',
        ];
    }
}
