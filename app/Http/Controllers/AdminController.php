<?php

namespace App\Http\Controllers;

use App\Exports\PaymentRequestExport;
use App\Exports\PendingPaymentRequestsExport;
use App\Exports\ApprovedPaymentRequestsExport;
use App\Exports\DonePaymentRequestsExport;
use App\Exports\RejectedPaymentRequestsExport;
use App\Models\Admin;
use App\Models\PaymentApproval;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Barryvdh\DomPDF\Facade\Pdf;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;
use App\Mail\AdminStatusMail;
use App\Mail\AdminPaymentStatusMail;
use App\Mail\CommercialRequestApprovalStatusMail;
use App\Models\CommercialRequest;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    public function adminLoginView()
    {
        return view('admin.admin-login');
    }

    public function adminRegisterView()
    {
        return view('admin.admin-register');
    }

    // Admin Register
    public function adminRegister(Request $request)
    {
        try {
            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'email' => 'required|string|email|max:255|unique:admins,email',
                'password' => 'required|string|min:8|confirmed',
            ], [
                'name.required' => 'Name is required.',
                'email.required' => 'Email is required.',
                'email.email' => 'Please enter a valid email address.',
                'email.unique' => 'This email is already registered.',
                'password.required' => 'Password is required.',
                'password.min' => 'Password must be at least 8 characters.',
                'password.confirmed' => 'Password confirmation does not match.',
            ]);

            // Create admin
            Admin::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
            ]);

            return redirect()->route('admin.login')
                ->with('success', 'Registration successful! Please log in.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->back()
                ->withErrors($e->validator)
                ->withInput()
                ->with('error', 'There were some errors with your registration.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Something went wrong. Please try again.');
        }
    }

    // Admin Login
    public function adminLogin(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|string|email',
            'password' => 'required|string|min:8',
        ]);

        if (
            Auth::guard('admin')->attempt([
                'email' => $validated['email'],
                'password' => $validated['password'],
            ])
        ) {
            $request->session()->regenerate();
            return redirect()->route('admin.dashboard')
                ->with('success', 'Welcome Admin!');
        }

        return back()->withErrors([
            'error' => 'Invalid email or password.',
        ])->withInput();
    }

    // Logout
    public function adminLogout(Request $request)
    {
        Auth::guard('admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login')
            ->with('success', 'You have been logged out.');
    }

    // Payment PDF
    public function paymentPdfDownload($id)
    {
        $payment = PaymentApproval::findOrFail($id);

        // If you need to process the request_for data in the controller instead of the view:
        $selectedOptions = [];
        if (!empty($payment->request_for)) {
            if (is_string($payment->request_for)) {
                $decoded = json_decode($payment->request_for, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $selectedOptions = $decoded;
                } else {
                    // Extract options from text
                    $text = $payment->request_for;
                    $options = [
                        'Material Purchase',
                        'Material Due Payment',
                        'Advance for Materials',
                        'Tools & Machinery Purchase',
                        'Plant Machinery Rent',
                        'Labour Cont. Payment',
                        'Labour Cont. Due Payment',
                        'Advance for Tools',
                        'Establish (room rent, cooking utensils)',
                    ];

                    foreach ($options as $option) {
                        if (stripos($text, $option) !== false) {
                            $selectedOptions[] = $option;
                        }
                    }
                }
            } elseif (is_array($payment->request_for)) {
                $selectedOptions = $payment->request_for;
            }
        }

        $pdf = Pdf::loadView('pdf.payment', compact('payment', 'selectedOptions'));
        return $pdf->download('payment-approval-' . $id . '.pdf');
    }


    public function adminDashboardView(Request $request)
    {

        $query = PaymentApproval::with('user');


        if ($request->filled('search')) {
            $search = $request->search;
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

        if ($request->filled('date')) {
            $query->whereDate('date', $request->date);
        }

        $paymentRequestDetails = $query->orderBy('id', 'desc')->paginate(8)->appends($request->all());

        $todayPending = PaymentApproval::where('status', 'pending')->whereDate('created_at', \Carbon\Carbon::today())->count();
        $totalPending = PaymentApproval::where('status', 'pending')->count();
        $approvedRequests = PaymentApproval::where('status', 'approved')->count();
        $pendingFromAccounts = PaymentApproval::where('status', 'approved')->where('payment_status', 'Pending')->count();
        $paymentDone = PaymentApproval::where('status', 'approved')->where('payment_status', 'Done')->count();
        $rejectedRequests = PaymentApproval::where('status', 'rejected')->count();

        return view('admin.admin-dashboard', compact(
            'paymentRequestDetails',
            'todayPending',
            'totalPending',
            'approvedRequests',
            'pendingFromAccounts',
            'paymentDone',
            'rejectedRequests'
        ));
    }

    public function adminPdfView($id)
    {
        $payment = PaymentApproval::findOrFail($id);
        return view('pdf.admin-payment', compact('payment'));
    }

    public function exportInExcel()
    {
        return Excel::download(new PaymentRequestExport, 'payment_requests.xlsx');
    }

    public function addRemarks(Request $request, $id)
    {
        $request->validate([
            'remarks' => 'nullable|string',
        ]);

        $payment = PaymentApproval::findOrFail($id);

        $payment->update([
            'remarks' => $request->remarks,
            'status' => 'remarked',
        ]);

        Mail::to('ranihati.construction@gmail.com')
            ->cc([
                'karmakarnetai866@gmail.com',
                'sayek@rconpl.in',
                'azaharuddin@rconpl.in',
                'rakibul@rconpl.in',
                'rubina.yashmin@rconpl.in',
                'payel.pal@rconpl.in',
                'sandip.das@rconpl.in',
                'soumen.singharoy@rconpl.in',
                'arindam.rcpl05@gmail.com',
                'subratadey.rcpl@gmail.com',
            ])
            ->send(new AdminStatusMail($payment, 'remarked'));

        return redirect()->back()->with('success', 'Remarks added successfully.');
    }

    public function approvedStatus($id)
    {
        $payment = PaymentApproval::findOrFail($id);

        $payment->update([
            'status' => 'approved',
        ]);

        Mail::to('ranihati.construction@gmail.com')
            ->cc([
                'karmakarnetai866@gmail.com',
                'sayek@rconpl.in',
                'azaharuddin@rconpl.in',
                'rakibul@rconpl.in',
                'rubina.yashmin@rconpl.in',
                'payel.pal@rconpl.in',
                'sandip.das@rconpl.in',
                'soumen.singharoy@rconpl.in',
                'arindam.rcpl05@gmail.com',
                'subratadey.rcpl@gmail.com',
            ])
            ->send(new AdminStatusMail($payment, 'approved'));

        return redirect()->back()->with('success', 'Payment request approved successfully.');
    }

    public function rejectedStatus(Request $request, $id)
    {

        $request->validate([
            'remarks' => 'nullable|string',
        ]);

        $payment = PaymentApproval::findOrFail($id);

        $payment->update([
            'remarks' => $request->remarks,
            'status' => 'rejected',
        ]);

        Mail::to('ranihati.construction@gmail.com')
            ->cc([
                'karmakarnetai866@gmail.com',
                'sayek@rconpl.in',
                'azaharuddin@rconpl.in',
                'rakibul@rconpl.in',
                'rubina.yashmin@rconpl.in',
                'payel.pal@rconpl.in',
                'sandip.das@rconpl.in',
                'soumen.singharoy@rconpl.in',
                'arindam.rcpl05@gmail.com',
                'subratadey.rcpl@gmail.com',
            ])
            ->send(new AdminStatusMail($payment, 'rejected'));

        return redirect()->back()->with('success', 'Payment request rejected successfully.');
    }

    // public function paymentStatus(Request $request, $id)
    // {
    //     $request->validate([
    //         'payment_status' => 'required|in:Pending,Done',
    //     ]);

    //     $payment = PaymentApproval::findOrFail($id);

    //     $payment->update([
    //         'payment_status' => $request->payment_status,
    //     ]);

    //     Mail::to('ranihati.construction@gmail.com')
    //         ->cc('karmakarnetai866@gmail.com')
    //         ->send(new AdminPaymentStatusMail($payment, $request->payment_status));

    //     return redirect()->back()->with('success', 'Payment status updated successfully.');
    // }

    public function editAmount(Request $request, $id)
    {
        $request->validate([
            'amount' => 'required|numeric',
            'amount_in_words' => 'required',
        ]);

        $payment = PaymentApproval::findOrFail($id);

        $payment->update([
            'amount' => $request->amount,
            'amount_in_words' => $request->amount_in_words
        ]);

        return redirect()->back()->with('success', 'Amount updated successfully.');
    }

    // Pending Requests
    // public function adminPendingRequestsView(Request $request)
    // {
    //     $query = PaymentApproval::with('user')
    //         ->where('status', 'pending');

    //     if ($request->filled('search')) {
    //         $search = $request->search;
    //         $query->where(function ($q) use ($search) {
    //             $q->where('vendor_name', 'like', "%{$search}%")
    //                 ->orWhere('vendor_code', 'like', "%{$search}%")
    //                 ->orWhere('remarks', 'like', "%{$search}%")
    //                 ->orWhere('status', 'like', "%{$search}%")
    //                 ->orWhere('site_name', 'like', "%{$search}%")
    //                 ->orWhere('amount', 'like', "%{$search}%")
    //                 ->orWhere('payment_status', 'like', "%{$search}%")
    //                 ->orWhereJsonContains('request_for', $search)
    //                 ->orWhereHas('user', function ($uq) use ($search) {
    //                     $uq->where('name', 'like', "%{$search}%")
    //                         ->orWhere('staff_code', 'like', "%{$search}%")
    //                         ->orWhere('email', 'like', "%{$search}%")
    //                         ->orWhere('mobile', 'like', "%{$search}%");
    //                 });
    //         });
    //     }

    //     if ($request->filled('date')) {
    //         $query->whereDate('date', $request->date);
    //     }

    //     $paymentRequestDetails = $query->orderBy('id', 'desc')->paginate(8)->appends($request->all());
    //     return view('admin.admin-pending-requests', compact('paymentRequestDetails'));
    // }

    public function adminPendingRequestsView(Request $request)
    {
        $query = PaymentApproval::with('user')
            ->where('status', 'pending');

        if ($request->filled('search')) {
            $search = $request->search;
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

        if ($request->filled('date')) {
            $query->whereDate('date', $request->date);
        }

        // Add date range filter
        if ($request->filled('from_date') && $request->filled('to_date')) {
            $query->whereBetween('date', [$request->from_date, $request->to_date]);
        } elseif ($request->filled('from_date')) {
            $query->whereDate('date', '>=', $request->from_date);
        } elseif ($request->filled('to_date')) {
            $query->whereDate('date', '<=', $request->to_date);
        }

        $paymentRequestDetails = $query->orderBy('id', 'desc')->paginate(8)->appends($request->all());
        return view('admin.admin-pending-requests', compact('paymentRequestDetails'));
    }

    // Export to Excel
    public function exportPendingRequests(Request $request)
    {
        $filters = [
            'search' => $request->input('search'),
            'date' => $request->input('date'),
            'from_date' => $request->input('from_date'),
            'to_date' => $request->input('to_date'),
        ];

        $fileName = 'pending_payment_requests_' . date('Y-m-d_His') . '.xlsx';
        return Excel::download(new PendingPaymentRequestsExport($filters), $fileName);
    }

    // Export Approved Requests
    public function exportApprovedRequests(Request $request)
    {
        $filters = [
            'search' => $request->input('search'),
            'date' => $request->input('date'),
            'from_date' => $request->input('from_date'),
            'to_date' => $request->input('to_date'),
        ];

        $fileName = 'approved_payment_requests_' . date('Y-m-d_His') . '.xlsx';
        return Excel::download(new ApprovedPaymentRequestsExport($filters), $fileName);
    }

    // Export Rejected Requests
    public function exportRejectedRequests(Request $request)
    {
        $filters = [
            'search' => $request->input('search'),
            'date' => $request->input('date'),
            'from_date' => $request->input('from_date'),
            'to_date' => $request->input('to_date'),
        ];

        $fileName = 'rejected_payment_requests_' . date('Y-m-d_His') . '.xlsx';
        return Excel::download(new RejectedPaymentRequestsExport($filters), $fileName);
    }

    // Export Done Requests
    public function exportDoneRequests(Request $request)
    {
        $filters = [
            'search' => $request->input('search'),
            'date' => $request->input('date'),
            'from_date' => $request->input('from_date'),
            'to_date' => $request->input('to_date'),
        ];

        $fileName = 'done_payment_requests_' . date('Y-m-d_His') . '.xlsx';
        return Excel::download(new DonePaymentRequestsExport($filters), $fileName);
    }

    // Approved Requests
    public function adminApprovedRequestsView(Request $request)
    {
        $query = PaymentApproval::with('user')
            ->where('status', 'approved')
            ->where('payment_status', 'Pending');

        if ($request->filled('search')) {
            $search = $request->search;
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

        if ($request->filled('date')) {
            $query->whereDate('date', $request->date);
        }

        // Add date range filter
        if ($request->filled('from_date') && $request->filled('to_date')) {
            $query->whereBetween('date', [$request->from_date, $request->to_date]);
        } elseif ($request->filled('from_date')) {
            $query->whereDate('date', '>=', $request->from_date);
        } elseif ($request->filled('to_date')) {
            $query->whereDate('date', '<=', $request->to_date);
        }

        $paymentRequestDetails = $query->orderBy('id', 'desc')->paginate(8)->appends($request->all());
        return view('admin.admin-approved-requests', compact('paymentRequestDetails'));
    }

    // Rejected Requests
    public function adminRejectedRequestsView(Request $request)
    {

        $query = PaymentApproval::with('user')
            ->where('status', 'rejected');

        if ($request->filled('search')) {
            $search = $request->search;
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

        if ($request->filled('date')) {
            $query->whereDate('date', $request->date);
        }

        if ($request->filled('from_date') && $request->filled('to_date')) {
            $query->whereBetween('date', [$request->from_date, $request->to_date]);
        } elseif ($request->filled('from_date')) {
            $query->whereDate('date', '>=', $request->from_date);
        } elseif ($request->filled('to_date')) {
            $query->whereDate('date', '<=', $request->to_date);
        }

        $paymentRequestDetails = $query->orderBy('id', 'desc')->paginate(8)->appends($request->all());
        return view('admin.admin-rejected-requests', compact('paymentRequestDetails'));
    }

    // All Requests
    public function adminAllRequestsView(Request $request)
    {
        $query = PaymentApproval::with('user');

        if ($request->filled('search')) {
            $search = $request->search;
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

        if ($request->filled('date')) {
            $query->whereDate('date', $request->date);
        }

        $paymentRequestDetails = $query->orderBy('id', 'desc')->paginate(8)->appends($request->all());
        return view('admin.admin-all-requests', compact('paymentRequestDetails'));
    }

    // All Requests
    public function adminPaymentsDoneView(Request $request)
    {
        $query = PaymentApproval::with('user')
            ->where('payment_status', 'Done')
            ->where('status', 'approved');

        if ($request->filled('search')) {
            $search = $request->search;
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

        if ($request->filled('date')) {
            $query->whereDate('date', $request->date);
        }

        if ($request->filled('from_date') && $request->filled('to_date')) {
            $query->whereBetween('date', [$request->from_date, $request->to_date]);
        } elseif ($request->filled('from_date')) {
            $query->whereDate('date', '>=', $request->from_date);
        } elseif ($request->filled('to_date')) {
            $query->whereDate('date', '<=', $request->to_date);
        }

        $paymentRequestDetails = $query->orderBy('id', 'desc')->paginate(8)->appends($request->all());
        return view('admin.admin-payment-done', compact('paymentRequestDetails'));
    }


    // Profile
    public function adminProfileView()
    {
        return view('admin.admin-profile');
    }

    public function adminUpdateProfile(Request $request)
    {
        $request->validate([
            'name' => 'nullable|string|max:255',
            'password' => 'nullable|string|min:8|confirmed',
        ]);

        $user = Auth::guard('admin')->user();

        // Update name if provided
        if ($request->filled('name')) {
            $user->name = $request->name;
        }

        // Update password if provided
        if ($request->filled('password')) {
            $user->password = Hash::make($request->password);
        }

        $user->save();

        return redirect()->back()->with('success', 'Profile Updated Successfully');
    }

    // Commercial(My) Request View
    public function adminMyRequestView(Request $request)
    {
        $query = CommercialRequest::query();

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('approval_status', 'like', "%{$search}%")
                    ->orWhere('payment_status', 'like', "%{$search}%")
                    ->orWhere('payment_type', 'like', "%{$search}%")
                    ->orWhere('amount', 'like', "%{$search}%")
                    ->orWhere('amount_in_words', 'like', "%{$search}%")
                    ->orWhere('remarks', 'like', "%{$search}%")
                    ->orWhere('reject_remarks', 'like', "%{$search}%");
            });
        }

        if ($request->filled('date')) {
            $query->whereDate('date', $request->date);
        }

        $myRequests = $query->orderBy('id', 'desc')
            ->paginate(10)
            ->appends($request->all());

        return view('admin.admin-commercial-requests', compact('myRequests'));
    }

    public function adminMyRequestApprove($id)
    {
        $request = CommercialRequest::findOrFail($id);
        $request->approval_status = 'approved';
        $request->save();

        // Send mail with request data
        Mail::to('sayek@rconpl.in')
            ->cc([
                'karmakarnetai866@gmail.com',
            ])
            ->send(new CommercialRequestApprovalStatusMail($request));

        return redirect()->back()->with('success', 'Request Approved Successfully');
    }

    public function adminMyAmountRequestUpdate(Request $request, $id)
    {
        $request->validate([
            'amount' => 'numeric',
            'amount_in_words' => 'string',
        ]);

        $payment = CommercialRequest::findOrFail($id);

        $payment->update([
            'amount' => $request->amount,
            'amount_in_words' => $request->amount_in_words,
        ]);

        return redirect()->back()->with('success', 'Amount updated successfully!');
    }

    public function adminMyRequestReject(Request $request, $id)
    {

        $request->validate([
            'reject_remarks' => 'nullable|string',
        ]);

        $payment = CommercialRequest::findOrFail($id);

        $payment->update([
            'reject_remarks' => $request->reject_remarks,
            'approval_status' => 'rejected',
        ]);

        return redirect()->back()->with('success', 'Payment request rejected successfully.');
    }

    public function adminShowMyRequestPdf($id)
    {
        $payment = CommercialRequest::findOrFail($id);
        return view('account.account-my-request-pdf-view', compact('payment'));
    }
}
