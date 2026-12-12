<?php

namespace App\Http\Controllers;

use App\Services\FirestoreStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function index(Request $request, InventoryController $inventory): View
    {
        return $inventory->renderView($request, 'inventory-management');
    }

    public function store(Request $request, FirestoreStore $firestore): RedirectResponse
    {
        $data = $this->validateCategory($request);
        if ($this->nameTaken($firestore, $data['name'])) {
            return back()->withInput()->withErrors(['name' => "A category called '{$data['name']}' already exists."]);
        }

        $data['created_at'] = now()->toISOString();
        $data['updated_at'] = $data['created_at'];
        $category = $firestore->create('categories', $data);

        return redirect()->route('categories.index')->with('success', "Category '{$category['name']}' added.");
    }

    public function update(Request $request, string $categoryId, FirestoreStore $firestore): RedirectResponse
    {
        $current = $firestore->find('categories', $categoryId);
        abort_unless($current, 404);

        $data = $this->validateCategory($request);
        if ($this->nameTaken($firestore, $data['name'], $categoryId)) {
            return back()->withInput()->withErrors(['name' => "A category called '{$data['name']}' already exists."]);
        }

        $data['updated_at'] = now()->toISOString();
        $updated = $firestore->update('categories', $categoryId, $data);

        // Products store the category as a plain string, so a rename must
        // cascade or the catalog would split across the old and new names.
        if (strcasecmp((string) ($current['name'] ?? ''), $data['name']) !== 0) {
            foreach ($firestore->all('products') as $product) {
                if (strcasecmp((string) ($product['category'] ?? ''), (string) $current['name']) === 0) {
                    $firestore->update('products', (string) $product['id'], [
                        'category' => $data['name'],
                        'updated_at' => $data['updated_at'],
                    ]);
                }
            }
        }

        return redirect()->route('categories.index')->with('success', "Category '{$updated['name']}' updated.");
    }

    public function destroy(string $categoryId, FirestoreStore $firestore): RedirectResponse
    {
        $current = $firestore->find('categories', $categoryId);
        abort_unless($current, 404);

        $inUse = collect($firestore->all('products'))
            ->contains(fn (array $product): bool => strcasecmp((string) ($product['category'] ?? ''), (string) $current['name']) === 0);
        if ($inUse) {
            return back()->withErrors(['category' => "Category '{$current['name']}' still has products. Rename or remove those products first."]);
        }

        $firestore->delete('categories', $categoryId);

        return redirect()->route('categories.index')->with('success', "Category '{$current['name']}' removed.");
    }

    /** @return array{name:string, default_location:?string, reorder_point:?int} */
    private function validateCategory(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'default_location' => ['nullable', 'string', 'max:120'],
            'reorder_point' => ['nullable', 'integer', 'min:0'],
        ]);

        return [
            'name' => trim($data['name']),
            'default_location' => isset($data['default_location']) && trim($data['default_location']) !== ''
                ? trim($data['default_location'])
                : null,
            'reorder_point' => isset($data['reorder_point']) && $data['reorder_point'] !== '' && $data['reorder_point'] !== null
                ? (int) $data['reorder_point']
                : null,
        ];
    }

    private function nameTaken(FirestoreStore $firestore, string $name, ?string $exceptId = null): bool
    {
        return collect($firestore->all('categories'))
            ->contains(fn (array $row): bool => ($row['id'] ?? null) !== $exceptId
                && strcasecmp(trim((string) ($row['name'] ?? '')), $name) === 0);
    }
}
