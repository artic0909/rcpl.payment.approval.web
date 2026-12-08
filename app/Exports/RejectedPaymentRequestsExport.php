<?php

namespace App\Exports;

use App\Models\PaymentApproval;

class RejectedPaymentRequestsExport extends BasePaymentRequestsExport
{
    public function query()
    {
        $query = PaymentApproval::with('user')
            ->where('status', 'rejected');

        return $this->applyFilters($query);
    }

    public function headings(): array
    {
        return [
            'Date',
            'Reason',
            'Vendor Details',
            'Amount',
            'Site Name',
            'Request For',
            'Item Description',
            'Staff Name',
            'Staff Code',
            'Approval Status',
        ];
    }

    public function map($request): array
    {
        return [
            $this->formatDate($request),
            $request->remarks ?? 'No Reason',
            $this->formatVendorDetails($request),
            '₹ ' . number_format($request->amount, 2),
            $request->site_name ?? 'N/A',
            $this->formatRequestFor($request),
            $request->item_description ?? 'N/A',
            $request->user->name ?? 'N/A',
            $request->user->staff_code ?? 'N/A',
            $request->status ?? 'N/A',
        ];
    }
}
