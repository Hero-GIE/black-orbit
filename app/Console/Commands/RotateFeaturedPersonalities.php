<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Services\FirebaseTokenService;
use Throwable;

class RotateFeaturedPersonalities extends Command
{
    protected $signature = 'personalities:rotate-featured';

    protected $description = 'Randomly select five featured personalities daily';

    public function handle(FirebaseTokenService $firebase)
    {
        try {
            $projectId = config('services.firebase.project_id')
                ?: env('FIREBASE_PROJECT_ID');

            $token = $firebase->getToken();

            if (!$projectId || !$token) {
                throw new \RuntimeException('Firebase project ID or token is missing.');
            }

            $baseUrl = "https://firestore.googleapis.com/v1/projects/{$projectId}/databases/(default)/documents/personalities";

            $documents = [];
            $pageToken = null;

            do {
                $response = Http::withToken($token)
                    ->timeout(30)
                    ->get($baseUrl, array_filter([
                        'pageSize' => 100,
                        'pageToken' => $pageToken,
                    ]));

                $response->throw();

                $data = $response->json();

                $documents = array_merge(
                    $documents,
                    $data['documents'] ?? []
                );

                $pageToken = $data['nextPageToken'] ?? null;

            } while ($pageToken);

            if (empty($documents)) {
                $this->info('No personalities found.');
                return self::SUCCESS;
            }

            // Randomly select up to five personalities.
            shuffle($documents);

            $featuredIds = collect($documents)
                ->take(5)
                ->map(fn ($doc) => basename($doc['name']))
                ->flip();

            // Update ONLY the featured field.
            foreach ($documents as $doc) {
                $id = basename($doc['name']);

                $featured = $featuredIds->has($id);

                $url = "https://firestore.googleapis.com/v1/{$doc['name']}";

                $update = Http::withToken($token)
                    ->timeout(30)
                    ->patch($url . '?updateMask.fieldPaths=featured', [
                        'fields' => [
                            'featured' => [
                                'booleanValue' => $featured
                            ]
                        ]
                    ]);

                $update->throw();
            }

            Log::info('Daily featured personalities rotated', [
                'total' => count($documents),
                'featured' => $featuredIds->keys()->all(),
            ]);

            $this->info('Successfully selected five featured personalities.');

            return self::SUCCESS;

        } catch (Throwable $e) {
            Log::error('Featured personalities rotation failed', [
                'error' => $e->getMessage(),
            ]);

            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
