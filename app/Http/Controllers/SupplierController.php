<?php

namespace App\Http\Controllers;

use App\Services\FirestoreStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Throwable;
use Illuminate\View\View;

class SupplierController extends Controller
{
    public function index(Request $request, InventoryController $inventory): View
    {
        return $inventory->renderView($request, 'suppliers');
    }

    public function store(Request $request, FirestoreStore $firestore): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:50'],
            'supplied_items' => ['required', 'string', 'max:500'],
            'store_address' => ['nullable', 'string', 'max:500'],
            'owner_name' => ['nullable', 'string', 'max:255'],
            'owner_email' => ['nullable', 'email', 'max:255'],
            'owner_phone' => ['nullable', 'string', 'max:50'],
        ]);
        if (collect($firestore->all('suppliers'))->contains(fn ($row) => strcasecmp($row['name'] ?? '', $data['name']) === 0)) {
            return back()->withInput()->withErrors(['name' => 'A supplier with this name already exists.']);
        }
        $data['created_at'] = now()->toISOString();
        $data['updated_at'] = $data['created_at'];
        $supplier = $firestore->create('suppliers', $data);

        return redirect()->route('suppliers.index')->with('success', "Supplier '{$supplier['name']}' added.");
    }

    public function update(Request $request, string $supplier, FirestoreStore $firestore): RedirectResponse
    {
        abort_unless($firestore->find('suppliers', $supplier), 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:50'],
            'supplied_items' => ['required', 'string', 'max:500'],
            'store_address' => ['nullable', 'string', 'max:500'],
            'owner_name' => ['nullable', 'string', 'max:255'],
            'owner_email' => ['nullable', 'email', 'max:255'],
            'owner_phone' => ['nullable', 'string', 'max:50'],
        ]);
        if (collect($firestore->all('suppliers'))->contains(fn ($row) => $row['id'] !== $supplier && strcasecmp($row['name'] ?? '', $data['name']) === 0)) {
            return back()->withInput()->withErrors(['name' => 'A supplier with this name already exists.']);
        }
        $data['updated_at'] = now()->toISOString();
        $updated = $firestore->update('suppliers', $supplier, $data);

        return redirect()->route('suppliers.index')->with('success', "Supplier '{$updated['name']}' updated.");
    }

    public function destroy(string $supplier, FirestoreStore $firestore): RedirectResponse
    {
        $current = $firestore->find('suppliers', $supplier);
        abort_unless($current, 404);
        $firestore->delete('suppliers', $supplier);

        return redirect()->route('suppliers.index')->with('success', "Supplier '{$current['name']}' removed.");
    }

    public function email(Request $request, FirestoreStore $firestore): RedirectResponse
    {
        $validated = $request->validate([
            'send_to_all' => ['required', 'boolean'],
            'supplier_ids' => ['required_unless:send_to_all,1', 'array', 'min:1', 'max:100'],
            'supplier_ids.*' => ['required', 'string', 'max:128'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $suppliers = collect($firestore->all('suppliers'))
            ->filter(fn (array $supplier) => ! empty($supplier['email']));
        if ($validated['send_to_all'] && $suppliers->count() > 100) {
            return back()->withInput()->withErrors(['send_to_all' => 'Email no more than 100 suppliers in one campaign.']);
        }
        if (! $validated['send_to_all']) {
            $selectedIds = array_unique($validated['supplier_ids'] ?? []);
            $suppliers = $suppliers->whereIn('id', $selectedIds);
            if ($suppliers->count() !== count($selectedIds)) {
                return back()->withInput()->withErrors(['supplier_ids' => 'One or more selected suppliers are no longer available.']);
            }
        }

        if ($suppliers->isEmpty()) {
            return back()->withInput()->withErrors(['supplier_ids' => 'There are no suppliers with an email address to contact.']);
        }
        if (in_array(config('mail.default'), ['log', 'array'], true)) {
            return back()->withInput()->withErrors(['email' => 'Configure a delivery mailer (SMTP, SES, Postmark, or Resend) before sending supplier emails.']);
        }

        $sent = 0;
        $failed = 0;
        foreach ($suppliers as $supplier) {
            try {
                Mail::raw($validated['body'], function ($message) use ($supplier, $validated): void {
                    $message->to($supplier['email'], $supplier['name'] ?? null)
                        ->subject($validated['subject']);
                });
                $sent++;
            } catch (Throwable $exception) {
                report($exception);
                $failed++;
            }
        }

        $message = "Email sent to {$sent} supplier(s).";
        if ($failed > 0) {
            return redirect()->route('suppliers.index')
                ->with('error', "{$message} {$failed} email(s) could not be sent; check the mail configuration and logs.");
        }

        return redirect()->route('suppliers.index')->with('success', $message);
    }
}
