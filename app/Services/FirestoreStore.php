<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use DateTimeInterface;
use Illuminate\Support\Str;
use RuntimeException;

/** Small Firestore REST client using a server-side service account. */
class FirestoreStore
{
    private function root(): string
    {
        $project = config('services.firebase.project_id');
        if (! $project || ! $this->credentials()) {
            throw new RuntimeException('Firestore is not configured. Set FIREBASE_PROJECT_ID and FIREBASE_CREDENTIALS in .env.');
        }

        return 'https://firestore.googleapis.com/v1/projects/'.$project.'/databases/'.rawurlencode(config('services.firebase.database', '(default)')).'/documents';
    }

    public function all(string $collection): array
    {
        $url = $this->root().'/'.$collection;
        $documents = [];
        do {
            $response = $this->request()->get($url, ['pageSize' => 1000] + (isset($pageToken) ? ['pageToken' => $pageToken] : []))->throw()->json();
            foreach ($response['documents'] ?? [] as $document) {
                $id = basename($document['name']);
                $documents[] = [
                    'id' => $id,
                    '__firestore_update_time' => $document['updateTime'] ?? null,
                ] + $this->decodeFields($document['fields'] ?? []);
            }
            $pageToken = $response['nextPageToken'] ?? null;
        } while ($pageToken);

        return $documents;
    }

    public function find(string $collection, string $id): ?array
    {
        $document = $this->request()->get($this->root().'/'.$collection.'/'.rawurlencode($id));
        if ($document->status() === 404) {
            return null;
        }
        $document->throw();

        return [
            'id' => basename($document['name']),
            '__firestore_update_time' => $document['updateTime'] ?? null,
        ] + $this->decodeFields($document['fields'] ?? []);
    }

    public function create(string $collection, array $data, ?string $id = null): array
    {
        $id ??= (string) Str::uuid();
        $document = $this->request()->post($this->root().'/'.$collection.'?documentId='.rawurlencode($id), [
            'fields' => $this->encodeFields($data),
        ])->throw()->json();

        return ['id' => basename($document['name'])] + $this->decodeFields($document['fields'] ?? []);
    }

    public function update(string $collection, string $id, array $data): array
    {
        $path = $this->root().'/'.$collection.'/'.rawurlencode($id);
        $query = implode('&', array_map(fn ($key) => 'updateMask.fieldPaths='.rawurlencode($key), array_keys($data)));
        $document = $this->request()->patch($path.'?'.$query, ['fields' => $this->encodeFields($data)])->throw()->json();

        return ['id' => basename($document['name'])] + $this->decodeFields($document['fields'] ?? []);
    }

    public function delete(string $collection, string $id): void
    {
        $this->request()->delete($this->root().'/'.$collection.'/'.rawurlencode($id))->throw();
    }

    /** Atomically updates stock and appends its audit movement. */
    public function recordMovement(
        array $product,
        array $movement,
        ?array $purchaseOrderUpdate = null,
        ?array $notification = null
    ): void
    {
        $document = $this->request()->get($this->root().'/products/'.rawurlencode((string) $product['id']))->throw()->json();
        $productName = $document['name'];
        $movementId = (string) Str::uuid();
        $movementName = $this->documentName('stock_movements', $movementId);
        $writes = [
            [
                'update' => ['name' => $productName, 'fields' => $this->encodeFields(
                    collect($product)->except(['id', '__firestore_update_time'])->all()
                )],
                'currentDocument' => [
                    'updateTime' => $product['__firestore_update_time'] ?? $document['updateTime'],
                ],
            ],
            [
                'update' => ['name' => $movementName, 'fields' => $this->encodeFields($movement)],
                'currentDocument' => ['exists' => false],
            ],
        ];
        if ($purchaseOrderUpdate !== null) {
            $orderDocument = $this->request()->get(
                $this->root().'/purchase_orders/'.rawurlencode((string) $purchaseOrderUpdate['id'])
            )->throw()->json();
            $writes[] = [
                'update' => [
                    'name' => $orderDocument['name'],
                    'fields' => $this->encodeFields($purchaseOrderUpdate['fields']),
                ],
                'currentDocument' => [
                    'updateTime' => $purchaseOrderUpdate['expected_update_time'] ?? $orderDocument['updateTime'],
                ],
            ];
        }
        if ($notification !== null) {
            $notification['movement_id'] = $movementId;
            $writes[] = [
                'update' => [
                    'name' => $this->documentName('notifications', (string) Str::uuid()),
                    'fields' => $this->encodeFields($notification),
                ],
                'currentDocument' => ['exists' => false],
            ];
        }
        $this->request()->post($this->root().':commit', ['writes' => $writes])->throw();
    }

    private function request()
    {
        return Http::withToken($this->accessToken())->acceptJson()->asJson()->timeout(25);
    }

    /** Firestore write resource names are relative resource paths, not REST URLs. */
    private function documentName(string $collection, string $id): string
    {
        return 'projects/'.config('services.firebase.project_id')
            .'/databases/'.config('services.firebase.database', '(default)')
            .'/documents/'.$collection.'/'.rawurlencode($id);
    }

    private function credentials(): ?array
    {
        $configured = config('services.firebase.credentials');
        if (! $configured) {
            return null;
        }
        $raw = str_starts_with(ltrim($configured), '{')
            ? $configured
            : (is_file($configured) ? file_get_contents($configured) : null);
        if (! is_string($raw)) {
            throw new RuntimeException('FIREBASE_CREDENTIALS could not be read as a file or JSON string.');
        }
        $credentials = json_decode($raw, true);
        if (! is_array($credentials)) {
            throw new RuntimeException('FIREBASE_CREDENTIALS must contain valid service-account JSON.');
        }

        return $credentials;
    }

    private function accessToken(): string
    {
        return Cache::remember('firebase_firestore_access_token', now()->addMinutes(50), function (): string {
            $credentials = $this->credentials();
            if (! $credentials || empty($credentials['client_email']) || empty($credentials['private_key'])) {
                throw new RuntimeException('FIREBASE_CREDENTIALS must point to a Firebase service-account JSON file.');
            }

            $now = time();
            $header = $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $claims = $this->base64Url(json_encode([
                'iss' => $credentials['client_email'],
                'scope' => 'https://www.googleapis.com/auth/datastore',
                'aud' => $credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ]));
            $unsigned = $header.'.'.$claims;
            if (! openssl_sign($unsigned, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('Could not sign the Firebase service-account assertion.');
            }
            $assertion = $unsigned.'.'.$this->base64Url($signature);
            $token = Http::asForm()->timeout(20)->post($credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ])->throw()->json('access_token');

            if (! $token) {
                throw new RuntimeException('Firebase did not return an access token.');
            }

            return $token;
        });
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function encodeFields(array $fields): array
    {
        $encoded = [];
        foreach ($fields as $key => $value) {
            if ($value instanceof FirestoreValue) {
                $encoded[$key] = match ($value->type) {
                    'reference' => ['referenceValue' => $value->value],
                    'geo_point' => ['geoPointValue' => $value->value],
                    'bytes' => ['bytesValue' => base64_encode($value->value)],
                };
            } elseif ($value instanceof DateTimeInterface) {
                $encoded[$key] = ['timestampValue' => $value->format('Y-m-d\TH:i:s.uP')];
            } elseif (is_int($value)) {
                $encoded[$key] = ['integerValue' => (string) $value];
            } elseif (is_float($value)) {
                $encoded[$key] = ['doubleValue' => $value];
            } elseif (is_bool($value)) {
                $encoded[$key] = ['booleanValue' => $value];
            } elseif (is_array($value)) {
                if (array_is_list($value)) {
                    $encoded[$key] = ['arrayValue' => [
                        'values' => array_map(
                            fn ($item) => $this->encodeFields(['value' => $item])['value'],
                            $value
                        ),
                    ]];
                } else {
                    $encoded[$key] = ['mapValue' => ['fields' => $this->encodeFields($value)]];
                }
            } elseif ($value === null) {
                $encoded[$key] = ['nullValue' => null];
            } else {
                $encoded[$key] = ['stringValue' => (string) $value];
            }
        }

        return $encoded;
    }

    private function decodeFields(array $fields): array
    {
        $decoded = [];
        foreach ($fields as $key => $field) {
            $decoded[$key] = match (true) {
                array_key_exists('stringValue', $field) => $field['stringValue'],
                array_key_exists('integerValue', $field) => (int) $field['integerValue'],
                array_key_exists('doubleValue', $field) => (float) $field['doubleValue'],
                array_key_exists('booleanValue', $field) => (bool) $field['booleanValue'],
                array_key_exists('nullValue', $field) => null,
                isset($field['mapValue']['fields']) => $this->decodeFields($field['mapValue']['fields']),
                isset($field['arrayValue']['values']) => array_map(
                    fn ($item) => $this->decodeFields(['value' => $item])['value'],
                    $field['arrayValue']['values']
                ),
                array_key_exists('timestampValue', $field) => $field['timestampValue'],
                array_key_exists('referenceValue', $field) => $field['referenceValue'],
                isset($field['geoPointValue']) => [
                    'latitude' => (float) $field['geoPointValue']['latitude'],
                    'longitude' => (float) $field['geoPointValue']['longitude'],
                ],
                array_key_exists('bytesValue', $field) => base64_decode($field['bytesValue'], true),
                default => null,
            };
        }

        return $decoded;
    }
}
