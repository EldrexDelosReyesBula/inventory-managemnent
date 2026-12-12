<?php

namespace App\Http\Controllers;

use App\Services\FirestoreStore;
use App\Services\InventorySettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Validation\Rule;

/**
 * Class SettingController
 *
 * Manages workspace-wide inventory preferences and the current user's display identity.
 */
class SettingController extends Controller
{
    /**
     * Display the settings tab.
     */
    public function index(Request $request, InventoryController $inventory): View
    {
        return $inventory->renderView($request, 'settings');
    }

    /**
     * Persist shared inventory preferences and keep account display details in session.
     */
    public function update(Request $request, FirestoreStore $firestore, InventorySettings $settings): RedirectResponse
    {
        $validated = $request->validate([
            'admin_name' => ['nullable', 'string', 'max:100'],
            'admin_email' => ['nullable', 'email', 'max:255'],
            'currency' => ['required', Rule::in(['USD ($)', 'EUR (€)', 'GBP (£)', 'PHP (₱)'])],
            'low_stock_threshold' => ['required', 'integer', 'min:1', 'max:1000'],
            'default_location' => ['required', 'string', 'max:100'],
            'daily_digest_enabled' => ['nullable', 'boolean'],
            'auto_reorder_enabled' => ['nullable', 'boolean'],
            'stale_stock_alerts_enabled' => ['nullable', 'boolean'],
        ]);

        $settings->save($firestore, [
            'currency' => $validated['currency'],
            'low_stock_threshold' => (int) $validated['low_stock_threshold'],
            'default_location' => trim($validated['default_location']),
            'daily_digest_enabled' => $request->boolean('daily_digest_enabled'),
            'auto_reorder_enabled' => $request->boolean('auto_reorder_enabled'),
            'stale_stock_alerts_enabled' => $request->boolean('stale_stock_alerts_enabled'),
        ]);

        $updates = [];
        if (!empty($validated['admin_name'])) {
            $updates['admin_name'] = $validated['admin_name'];
        }
        if (!empty($validated['admin_email'])) {
            $updates['admin_email'] = $validated['admin_email'];
        }

        session($updates);

        return redirect()
            ->route('settings.index')
            ->with('success', 'System settings updated successfully.');
    }
}
