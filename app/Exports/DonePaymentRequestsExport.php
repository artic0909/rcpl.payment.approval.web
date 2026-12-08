<?php

namespace App\Exports;

use App\Models\PaymentApproval;

class DonePaymentRequestsExport extends BasePaymentRequestsExport
{
    public function query()
    {
        $query = PaymentApproval::with('user')
            ->where('payment_status', 'Done')
            ->where('status', 'approved');

        return $this->applyFilters($query);
    }

    public function headings(): array
    {
        return [
            'Date',
            'Site Name',
            'Vendor Details',
            'Amount',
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
            $request->site_name ?? 'N/A',
            $this->formatVendorDetails($request),
            '₹ ' . number_format($request->amount, 2),
            $this->formatRequestFor($request),
            $request->item_description ?? 'N/A',
            $request->user->name ?? 'N/A',
            $request->user->staff_code ?? 'N/A',
        ];
    }
}
