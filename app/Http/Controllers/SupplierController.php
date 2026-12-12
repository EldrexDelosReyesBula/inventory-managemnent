<?php

namespace App\Http\Controllers;

use App\Services\FirestoreStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
}
