<?php

namespace App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

abstract class BasePaymentRequestsExport implements FromQuery, WithHeadings, WithMapping, WithStyles, ShouldAutoSize, WithColumnFormatting
{
    protected array $filters;

    public function __construct(array $filters = [])
    {
        $this->filters = $filters;
    }

    /**
     * Apply search, single date, and date range filters to the query.
     */
    protected function applyFilters(Builder $query): Builder
    {
        if (!empty($this->filters['search'])) {
            $search = $this->filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('vendor_name', 'like', "%{$search}%")
                    ->orWhere('vendor_code', 'like', "%{$search}%")
                    ->orWhere('remarks', 'like', "%{$search}%")
                    ->orWhere('status', 'like', "%{$search}%")
                    ->orWhere('site_name', 'like', "%{$search}%")
                    ->orWhere('amount', 'like', "%{$search}%")
                    ->orWhere('payment_status', 'like', "%{$search}%")
                    ->orWhereJsonContains('request_for', $search)
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('staff_code', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('mobile', 'like', "%{$search}%");
                    });
            });
        }

        if (!empty($this->filters['date'])) {
            $query->whereDate('date', $this->filters['date']);
        }

        if (!empty($this->filters['from_date']) && !empty($this->filters['to_date'])) {
            $query->whereBetween('date', [$this->filters['from_date'], $this->filters['to_date']]);
        } elseif (!empty($this->filters['from_date'])) {
            $query->whereDate('date', '>=', $this->filters['from_date']);
        } elseif (!empty($this->filters['to_date'])) {
            $query->whereDate('date', '<=', $this->filters['to_date']);
        }

        return $query->orderBy('id', 'desc');
    }

    protected function formatDate($request): string
    {
        $date = $request->date ? $request->date->format('d M Y') : 'N/A';

        if ($request->old_request_date) {
            $date .= ' (Old: ' . $request->old_request_date->format('d M Y') . ')';
        }

        return $date;
    }

    protected function formatRequestFor($request): string
    {
        return is_array($request->request_for) && !empty($request->request_for)
            ? implode(', ', $request->request_for)
            : 'N/A';
    }

    protected function formatVendorDetails($request): string
    {
        $name = $request->vendor_name ?? 'N/A';
        $code = $request->vendor_code ? strtoupper($request->vendor_code) : 'N/A';

        return "{$name} (CD: {$code})";
    }

    abstract protected function amountColumn(): string;

    public function columnFormats(): array
    {
        return [
            $this->amountColumn() => '"₹" #,##0.00',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true, 'size' => 12]],
        ];
    }
}
