<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;

class UserActivityController extends Controller
{
    public function index()
    {
        return view('admin.user-activities.index');
    }

    public function gameActivities()
{
    return view('admin.game-activities.index');
}

public function fetchGameReport(Request $request)
{
    try {
        $projectId = $this->projectId();
        $token     = $this->getFirebaseToken();

        if (!$token) {
            return response()->json([
                'success' => false,
                'message' => 'Not authenticated with Firebase',
            ], 401);
        }

        $snapshot = $this->getCachedSnapshot($projectId, $token);

        return response()->json([
            'success' => true,
            'data'    => [
                'game_stats' => $snapshot['gameStats'] ?? [],
            ],
        ]);
    } catch (\Throwable $e) {
        Log::error('Game report failed', [
            'msg'   => $e->getMessage(),
            'class' => get_class($e),
            'file'  => $e->getFile(),
            'line'  => $e->getLine(),
        ]);
        return response()->json([
            'success' => false,
            'message' => 'Error building game report: ' . $e->getMessage(),
        ], 500);
    }
}

    private function getFirebaseToken()
    {
        $token = session('firebase_token');
        if (empty($token)) {
            return null;
        }
        return $token;
    }

    private function projectId(): string
    {
        return (string) env('FIREBASE_PROJECT_ID', '');
    }

    private function intFromFirestore(?array $field): int
    {
        if (!$field) return 0;
        if (isset($field['integerValue'])) return (int) $field['integerValue'];
        if (isset($field['doubleValue']))  return (int) round((float) $field['doubleValue']);
        if (isset($field['stringValue']))  return (int) $field['stringValue'];
        return 0;
    }

    public function fetchReport(Request $request)
    {
        try {
            $projectId = $this->projectId();
            $token = $this->getFirebaseToken();

            if (!$token) {
                return response()->json([
                    'success' => false,
                    'message' => 'Not authenticated with Firebase',
                ], 401);
            }

            $search  = trim((string) $request->query('q', ''));
            $role    = trim((string) $request->query('role', ''));
            $sortBy  = trim((string) $request->query('sort', 'engagement'));
            $sortDir = strtolower(trim((string) $request->query('dir', 'desc'))) === 'asc' ? 'asc' : 'desc';

            Log::info('[fetchReport] params', [
                'search'   => $search,
                'role'     => $role,
                'sort_by'  => $sortBy,
                'sort_dir' => $sortDir,
            ]);

            $snapshot = $this->getCachedSnapshot($projectId, $token);

            $activities       = $snapshot['activities'];
            $usersMap         = $snapshot['users'];
            $cosmicMap        = $snapshot['cosmic'];
            $playersMap       = $snapshot['players'];
            $enrollmentCounts = $snapshot['enrollments'];
            $lastActivityMap  = $snapshot['lastActivity'];
            $overTime         = $snapshot['overTime'];
            $videoViews       = $snapshot['videoViews'];
            $articleViews     = $snapshot['articleViews'];
            $progressMap      = $snapshot['progress'] ?? [];
            $gameStats        = $snapshot['gameStats'] ?? [];
            $academyStats     = $snapshot['academyStats'] ?? [];

            $rows = [];
            $totals = [
                'articlesRead'      => 0,
                'factsRead'         => 0,
                'videosWatched'     => 0,
                'gamesCompleted'    => 0,
                'personalityview'   => 0,
                'quizzesCompleted'  => 0,
                'cosmicStars'       => 0,
                'spaceXp'           => 0,
                'courseEnrollments' => 0,
                'completedLessons'  => 0,
                'completedQuizzes'  => 0,
                'completedCourses'  => 0,
            ];
            $byRole = [];
            $activeUserCount = 0;

            foreach ($activities as $doc) {
                $fields = $doc['fields'] ?? [];

                $userId = '';
                if (!empty($fields['userid']['stringValue'])) {
                    $userId = $fields['userid']['stringValue'];
                } elseif (!empty($fields['uid']['stringValue'])) {
                    $userId = $fields['uid']['stringValue'];
                } else {
                    $userId = basename($doc['name'] ?? '');
                }
                if ($userId === '') continue;

                $user   = $usersMap[$userId] ?? null;
                $cosmic = $cosmicMap[$userId] ?? ['stars' => 0, 'completed_levels' => 0, 'total_levels' => 0];
                $player = $playersMap[$userId] ?? ['phase' => '—', 'xp' => 0, 'achievements' => 0];
                $enrolled = $enrollmentCounts[$userId] ?? 0;
                $lastActivity = $lastActivityMap[$userId] ?? null;

                $articlesRead     = $this->intFromFirestore($fields['articlesRead']     ?? null);
                $factsRead        = $this->intFromFirestore($fields['factsRead']        ?? null);
                $videosWatched    = $this->intFromFirestore($fields['videosWatched']    ?? null);
                $gamesCompleted   = $this->intFromFirestore($fields['gamesCompleted']   ?? null);
                $personalityView  = $this->intFromFirestore($fields['personalityview']  ?? null);
                $quizzesCompleted = $this->intFromFirestore($fields['quizzesCompleted'] ?? null);

                $engagementScore = $articlesRead + $factsRead + $videosWatched
                    + $gamesCompleted + $personalityView + $quizzesCompleted
                    + $cosmic['stars'] + (int) floor($player['xp'] / 100);

                $userProgress = $progressMap[$userId] ?? [
                    'total_completed_lessons' => 0,
                    'total_completed_quizzes' => 0,
                    'completed_courses'       => 0,
                    'courses'                 => [],
                ];

                $row = [
                    'user_id'          => $userId,
                    'username'         => $user['username']    ?? 'Unknown',
                    'email'            => $user['email']       ?? '',
                    'role'             => $user['role']        ?? 'student',
                    'institution'      => $user['institution'] ?? '',
                    'activities' => [
                        'articlesRead'     => $articlesRead,
                        'factsRead'        => $factsRead,
                        'videosWatched'    => $videosWatched,
                        'gamesCompleted'   => $gamesCompleted,
                        'personalityview'  => $personalityView,
                        'quizzesCompleted' => $quizzesCompleted,
                    ],
                    'cosmic' => $cosmic,
                    'space'  => $player,
                    'progress' => $userProgress,
                    'courses_enrolled' => $enrolled,
                    'last_activity'    => $lastActivity,
                    'engagement_score' => $engagementScore,
                ];

                if ($engagementScore === 0 && $enrolled === 0
                    && ($userProgress['total_completed_lessons'] ?? 0) === 0) continue;
                $activeUserCount++;

                if ($search !== '') {
                    $haystack = strtolower($row['username'] . ' ' . $row['email'] . ' ' . $row['institution']);
                    if (!str_contains($haystack, strtolower($search))) continue;
                }

                if ($role !== '' && $role !== 'all' && $row['role'] !== $role) continue;

                $rows[] = $row;

                $totals['articlesRead']      += $articlesRead;
                $totals['factsRead']          += $factsRead;
                $totals['videosWatched']      += $videosWatched;
                $totals['gamesCompleted']     += $gamesCompleted;
                $totals['personalityview']    += $personalityView;
                $totals['quizzesCompleted']   += $quizzesCompleted;
                $totals['cosmicStars']        += $cosmic['stars'];
                $totals['spaceXp']            += $player['xp'];
                $totals['courseEnrollments']  += $enrolled;
                $totals['completedLessons']   += $userProgress['total_completed_lessons'];
                $totals['completedQuizzes']   += $userProgress['total_completed_quizzes'];
                $totals['completedCourses']   += $userProgress['completed_courses'];

                $r = $row['role'];
                if (!isset($byRole[$r])) {
                    $byRole[$r] = [
                        'articlesRead' => 0, 'factsRead' => 0, 'videosWatched' => 0,
                        'gamesCompleted' => 0, 'personalityview' => 0, 'quizzesCompleted' => 0,
                        'users' => 0,
                    ];
                }
                $byRole[$r]['articlesRead']      += $articlesRead;
                $byRole[$r]['factsRead']         += $factsRead;
                $byRole[$r]['videosWatched']     += $videosWatched;
                $byRole[$r]['gamesCompleted']    += $gamesCompleted;
                $byRole[$r]['personalityview']   += $personalityView;
                $byRole[$r]['quizzesCompleted']  += $quizzesCompleted;
                $byRole[$r]['users']++;
            }

            usort($rows, function ($a, $b) use ($sortBy, $sortDir) {
                $av = $this->sortValue($a, $sortBy);
                $bv = $this->sortValue($b, $sortBy);

                if (is_string($av) && is_string($bv)) {
                    $cmp = strcasecmp($av, $bv);
                } else {
                    $cmp = $av <=> $bv;
                }

                if ($cmp === 0) {
                    $cmp = ($b['engagement_score'] ?? 0) <=> ($a['engagement_score'] ?? 0);
                }
                if ($cmp === 0) {
                    $cmp = strcasecmp($a['username'] ?? '', $b['username'] ?? '');
                }

                return $sortDir === 'asc' ? $cmp : -$cmp;
            });

            $topUsers = array_slice(array_map(fn($r) => [
                'username'         => $r['username'],
                'role'             => $r['role'],
                'engagement_score' => $r['engagement_score'],
            ], $rows), 0, 10);

            $engagementByType = [
                ['label' => 'Articles Read',        'value' => $articleViews['total_views'],  'color' => '#8ab4ff'],
                ['label' => 'Facts Read',            'value' => $totals['factsRead'],          'color' => '#75c594'],
                ['label' => 'Videos Watched',       'value' => $videoViews['total_views'],    'color' => '#ffcc66'],
                ['label' => 'Games Completed',      'value' => $totals['gamesCompleted'],     'color' => '#f69595'],
                ['label' => 'Personalities Viewed', 'value' => $totals['personalityview'],    'color' => '#b0b7bd'],
                ['label' => 'Quizzes Completed',    'value' => $totals['quizzesCompleted'],   'color' => '#96e6c9'],
            ];

            $engagementByRole = [];
            foreach ($byRole as $roleName => $counts) {
                $total = $counts['articlesRead'] + $counts['factsRead'] + $counts['videosWatched']
                       + $counts['gamesCompleted'] + $counts['personalityview'] + $counts['quizzesCompleted'];
                $engagementByRole[] = ['role' => $roleName, 'users' => $counts['users'], 'total' => $total];
            }
            usort($engagementByRole, fn($a, $b) => $b['total'] <=> $a['total']);

            return response()->json([
                'success' => true,
                'data' => [
                    'rows'               => $rows,
                    'totals'             => $totals,
                    'active_user_count'  => $activeUserCount,
                    'top_users'          => $topUsers,
                    'engagement_by_type' => $engagementByType,
                    'engagement_by_role' => $engagementByRole,
                    'over_time'          => $overTime,
                    'video_views'        => [
                        'total'      => $videoViews['total_views'],
                        'top_video'  => $videoViews['top_video'],
                        'top_videos' => array_slice($videoViews['videos'], 0, 4),
                        'videos'     => $videoViews['videos'],
                    ],
                    'article_views' => [
                        'total'        => $articleViews['total_views'],
                        'top_article'  => $articleViews['top_article'],
                        'top_articles' => array_slice($articleViews['articles'], 0, 4),
                        'articles'     => $articleViews['articles'],
                    ],
                    'progress_summary' => [
                        'total_completed_lessons' => $totals['completedLessons'],
                        'total_completed_quizzes' => $totals['completedQuizzes'],
                        'total_completed_courses' => $totals['completedCourses'],
                        'users_with_progress'     => count(array_filter($progressMap, fn($p) => !empty($p['courses']))),
                    ],
                    'game_stats'    => $gameStats,
                    'academy_stats' => $academyStats,
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('UserActivity report failed', [
                'msg'   => $e->getMessage(),
                'class' => get_class($e),
                'file'  => $e->getFile(),
                'line'  => $e->getLine(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Error building report: ' . $e->getMessage(),
                'type'    => get_class($e),
            ], 500);
        }
    }

    private function getCachedSnapshot(string $projectId, string $token): array
    {
        $cacheKey = 'user_activity_snapshot:' . sha1($projectId);
        $ttl      = app()->environment('local') ? 30 : 300;

        return Cache::remember($cacheKey, now()->addSeconds($ttl), function () use ($projectId, $token) {
            $activities   = $this->fetchAllDocuments($projectId, $token, 'user_activities');
            $users        = $this->fetchUsersMap($projectId, $token);
            $cosmic       = $this->fetchCosmicMap($projectId, $token);
            $players      = $this->fetchPlayersMap($projectId, $token);
            $enrollments  = $this->fetchEnrollmentCounts($projectId, $token);
            $videoViews   = $this->fetchVideoViews($projectId, $token);
            $articleViews = $this->fetchArticleViews($projectId, $token);
            $progress     = $this->fetchProgressMap($projectId, $token);
            $gameStats    = $this->fetchGameStats($projectId, $token);
            $academyStats = $this->fetchAcademyStats($projectId, $token);

            [$lastActivity, $overTime] = $this->fetchActivityLogStats($projectId, $token);

            return [
                'activities'   => $activities,
                'users'        => $users,
                'cosmic'       => $cosmic,
                'players'      => $players,
                'enrollments'  => $enrollments,
                'lastActivity' => $lastActivity,
                'overTime'     => $overTime,
                'videoViews'   => $videoViews,
                'articleViews' => $articleViews,
                'progress'     => $progress,
                'gameStats'    => $gameStats,
                'academyStats' => $academyStats,
            ];
        });
    }

    private function sortValue(array $row, string $sortBy): mixed
    {
        return match ($sortBy) {
            'articles'      => (int) ($row['activities']['articlesRead'] ?? 0),
            'facts'         => (int) ($row['activities']['factsRead'] ?? 0),
            'videos'        => (int) ($row['activities']['videosWatched'] ?? 0),
            'games'         => (int) ($row['activities']['gamesCompleted'] ?? 0),
            'personalities' => (int) ($row['activities']['personalityview'] ?? 0),
            'quizzes'       => (int) ($row['activities']['quizzesCompleted'] ?? 0),
            'stars'         => (int) ($row['cosmic']['stars'] ?? 0),
            'xp'            => (int) ($row['space']['xp'] ?? 0),
            'courses'       => (int) ($row['courses_enrolled'] ?? 0),
            'lessons'       => (int) ($row['progress']['total_completed_lessons'] ?? 0),
            'coursesdone'   => (int) ($row['progress']['completed_courses'] ?? 0),
            'username'      => (string) ($row['username'] ?? ''),
            default         => (int) ($row['engagement_score'] ?? 0),
        };
    }

    private function fetchAllDocuments(string $projectId, string $token, string $collection): array
    {
        $baseUrl = "https://firestore.googleapis.com/v1/projects/{$projectId}/databases/(default)/documents/{$collection}";
        $docs    = [];
        $pageToken = null;

        for ($page = 0; $page < 50; $page++) {
            $query = ['pageSize' => 300];
            if ($pageToken) {
                $query['pageToken'] = $pageToken;
            }
            $url = $baseUrl . '?' . http_build_query($query);

            $resp = Http::withHeaders(['Authorization' => 'Bearer ' . $token])
                ->timeout(60)
                ->get($url);

            if (!$resp->successful()) {
                Log::error('[fetchAllDocuments] Firestore fetch failed', [
                    'collection' => $collection,
                    'status'     => $resp->status(),
                    'body'       => substr($resp->body(), 0, 500),
                    'page'       => $page,
                ]);
                break;
            }

            $data = $resp->json();
            foreach ($data['documents'] ?? [] as $doc) {
                $docs[] = $doc;
            }

            $pageToken = $data['nextPageToken'] ?? null;
            if (!$pageToken) {
                break;
            }
        }

        return $docs;
    }

    private function fetchUsersMap(string $projectId, string $token): array
    {
        $docs = $this->fetchAllDocuments($projectId, $token, 'users');
        $map  = [];

        foreach ($docs as $doc) {
            $fields = $doc['fields'] ?? [];
            $uid = $fields['uid']['stringValue'] ?? basename($doc['name'] ?? '');
            if (empty($uid)) continue;
            $map[$uid] = [
                'username'    => $fields['username']['stringValue']    ?? 'Unknown',
                'email'       => $fields['email']['stringValue']       ?? '',
                'role'        => $fields['role']['stringValue']        ?? 'student',
                'institution' => $fields['institution']['stringValue'] ?? '',
            ];
        }

        return $map;
    }

    private function fetchArticleViews(string $projectId, string $token): array
    {
        $articles   = [];
        $totalViews = 0;

        $docs = $this->fetchAllDocuments($projectId, $token, 'articles');

        foreach ($docs as $doc) {
            $fields    = $doc['fields'] ?? [];
            $articleId = basename($doc['name'] ?? '');
            if (empty($articleId)) continue;

            $views = $this->intFromFirestore($fields['viewcount'] ?? null);

            $articles[] = [
                'article_id'   => $articleId,
                'title'        => $fields['title']['stringValue']    ?? 'Untitled article',
                'slug'         => $fields['slug']['stringValue']     ?? $articleId,
                'category'     => $fields['category']['stringValue'] ?? '',
                'author'       => $fields['author']['stringValue']   ?? '',
                'image'        => $fields['image']['stringValue']    ?? '',
                'published_at' => $fields['publishedAt']['timestampValue']
                               ?? $fields['createdAt']['timestampValue']
                               ?? '',
                'views'        => $views,
            ];

            $totalViews += $views;
        }

        usort($articles, fn($a, $b) => $b['views'] <=> $a['views']);

        return [
            'articles'    => $articles,
            'total_views' => $totalViews,
            'top_article' => $articles[0] ?? null,
        ];
    }

    private function fetchProgressMap(string $projectId, string $token): array
    {
        $map = [];

        $progressDocs = $this->fetchAllDocuments($projectId, $token, 'progress');

        foreach ($progressDocs as $progressDoc) {
            $userId = basename($progressDoc['name'] ?? '');
            if (empty($userId)) continue;

            $subDocs = $this->fetchAllDocuments($projectId, $token, "progress/{$userId}/courses");

            $totalLessons = 0;
            $totalQuizzes = 0;
            $completedCourses = 0;
            $courses = [];

            foreach ($subDocs as $doc) {
                $fields = $doc['fields'] ?? [];
                $courseId = basename($doc['name'] ?? '');
                if (empty($courseId)) continue;

                $completedLessons = [];
                foreach ($fields['completedLessons']['arrayValue']['values'] ?? [] as $v) {
                    if (isset($v['stringValue'])) $completedLessons[] = $v['stringValue'];
                }

                $completedQuizzes = [];
                foreach ($fields['completedQuizzes']['arrayValue']['values'] ?? [] as $v) {
                    if (isset($v['stringValue'])) $completedQuizzes[] = $v['stringValue'];
                }

                $isCompleted = (bool) ($fields['completed']['booleanValue'] ?? false);

                $courses[] = [
                    'course_id'         => $fields['courseid']['stringValue']    ?? $courseId,
                    'course_title'      => $fields['coursetitle']['stringValue'] ?? '',
                    'completed'         => $isCompleted,
                    'completed_lessons' => $completedLessons,
                    'completed_quizzes' => $completedQuizzes,
                    'updated_at'        => $fields['updatedAt']['timestampValue']
                                        ?? $fields['createdAt']['timestampValue']
                                        ?? '',
                ];

                $totalLessons += count($completedLessons);
                $totalQuizzes += count($completedQuizzes);
                if ($isCompleted) $completedCourses++;
            }

            $map[$userId] = [
                'total_completed_lessons' => $totalLessons,
                'total_completed_quizzes' => $totalQuizzes,
                'completed_courses'       => $completedCourses,
                'courses'                 => $courses,
            ];
        }

        return $map;
    }

    private function fetchCosmicMap(string $projectId, string $token): array
    {
        $docs = $this->fetchAllDocuments($projectId, $token, 'cosmic_word_search_progress');
        $map  = [];

        foreach ($docs as $doc) {
            $fields = $doc['fields'] ?? [];
            $userId = basename($doc['name'] ?? '');
            if (empty($userId)) continue;

            $stars = $this->intFromFirestore($fields['totalStars'] ?? null);
            $completedLevels = 0;
            $totalLevels = 0;

            if (isset($fields['levels']['mapValue']['fields'])) {
                foreach ($fields['levels']['mapValue']['fields'] as $level) {
                    if (!isset($level['mapValue']['fields'])) continue;
                    $levelData = $level['mapValue']['fields'];
                    if (isset($levelData['levelId'])) {
                        $totalLevels++;
                        if (!empty($levelData['completed']['booleanValue'])) {
                            $completedLevels++;
                        }
                    }
                }
            }

            $map[$userId] = [
                'stars'            => $stars,
                'completed_levels' => $completedLevels,
                'total_levels'     => $totalLevels,
            ];
        }

        return $map;
    }

    private function fetchPlayersMap(string $projectId, string $token): array
    {
        $docs = $this->fetchAllDocuments($projectId, $token, 'players');
        $map  = [];

        foreach ($docs as $doc) {
            $fields = $doc['fields'] ?? [];
            $userId = basename($doc['name'] ?? '');
            if (empty($userId)) continue;

            $achievementsCount = 0;
            if (isset($fields['achievements']['arrayValue']['values'])) {
                $achievementsCount = count($fields['achievements']['arrayValue']['values']);
            }

            $map[$userId] = [
                'phase'        => $fields['phase']['stringValue'] ?? 'menu',
                'xp'           => $this->intFromFirestore($fields['xp'] ?? null),
                'achievements' => $achievementsCount,
            ];
        }

        return $map;
    }

private function fetchEnrollmentCounts(string $projectId, string $token): array
{
    $counts = [];

    foreach (['space_academy', 'courses'] as $collection) {
        $docs = $this->fetchAllDocuments($projectId, $token, $collection);
        foreach ($docs as $doc) {
            $fields = $doc['fields'] ?? [];
            foreach ($fields['enrolledUsers']['arrayValue']['values'] ?? [] as $val) {
                $uid = $val['stringValue'] ?? null;
                if ($uid) {
                    $counts[$uid] = ($counts[$uid] ?? 0) + 1;
                }
            }
        }
    }

    return $counts;
}

 private function fetchVideoViews(string $projectId, string $token): array
{
    $videos     = [];
    $totalViews = 0;

    // Source A: space_academy lessons
    $academyDocs = $this->fetchAllDocuments($projectId, $token, 'space_academy');
    foreach ($academyDocs as $courseDoc) {
        $courseId = basename($courseDoc['name'] ?? '');
        if (empty($courseId)) continue;
        $courseName = $courseDoc['fields']['coursename']['stringValue'] ?? '';

        $lessons = $this->fetchAllDocuments(
            $projectId, $token, "space_academy/{$courseId}/lessons"
        );
        foreach ($lessons as $lessonDoc) {
            $fields   = $lessonDoc['fields'] ?? [];
            $lessonId = basename($lessonDoc['name'] ?? '');
            if (empty($lessonId)) continue;

            $videoUrl = $fields['videourl']['stringValue'] ?? '';
            if ($videoUrl === '') continue;

            $views = $this->intFromFirestore($fields['views'] ?? null)
                   + $this->intFromFirestore($fields['viewCount'] ?? null);

            $videos[] = [
                'video_id'  => $lessonId,
                'lesson_id' => $fields['lessonid']['stringValue'] ?? $lessonId,
                'course_id' => $fields['courseid']['stringValue'] ?? $courseId,
                'course'    => $courseName,
                'title'     => $fields['title']['stringValue'] ?? 'Untitled lesson',
                'video_url' => $videoUrl,
                'views'     => $views,
            ];
            $totalViews += $views;
        }
    }

    // Source B: courses lessons
    $courseDocs = $this->fetchAllDocuments($projectId, $token, 'courses');
    foreach ($courseDocs as $courseDoc) {
        $courseId = basename($courseDoc['name'] ?? '');
        if (empty($courseId)) continue;
        $courseName = $courseDoc['fields']['coursename']['stringValue'] ?? '';

        $lessons = $this->fetchAllDocuments(
            $projectId, $token, "courses/{$courseId}/lessons"
        );
        foreach ($lessons as $lessonDoc) {
            $fields   = $lessonDoc['fields'] ?? [];
            $lessonId = basename($lessonDoc['name'] ?? '');
            if (empty($lessonId)) continue;

            $videoUrl = $fields['videourl']['stringValue'] ?? '';
            if ($videoUrl === '') continue;

            $views = $this->intFromFirestore($fields['views'] ?? null)
                   + $this->intFromFirestore($fields['viewCount'] ?? null);

            $videos[] = [
                'video_id'  => $lessonId,
                'lesson_id' => $fields['lessonid']['stringValue'] ?? $lessonId,
                'course_id' => $fields['courseid']['stringValue'] ?? $courseId,
                'course'    => $courseName,
                'title'     => $fields['title']['stringValue'] ?? 'Untitled lesson',
                'video_url' => $videoUrl,
                'views'     => $views,
            ];
            $totalViews += $views;
        }
    }

    usort($videos, fn($a, $b) => $b['views'] <=> $a['views']);

    return [
        'videos'      => $videos,
        'total_views' => $totalViews,
        'top_video'   => $videos[0] ?? null,
    ];
}

    /**
     * Aggregate stats from the `devices` collection.
     * Each doc = one game install. All counters live in doc.fields.counters.mapValue.fields.
     */
    private function fetchGameStats(string $projectId, string $token): array
    {
        $docs = $this->fetchAllDocuments($projectId, $token, 'devices');

        $totalDevices   = 0;
        $totalSessions  = 0;
        $totalSeconds   = 0;
        $totalMissions  = 0;
        $moonDescents   = 0;
        $sceneSeconds   = [];
        $sceneEnters    = [];
        $devices        = [];

        foreach ($docs as $doc) {
            $fields   = $doc['fields'] ?? [];
            $deviceId = basename($doc['name'] ?? '');
            if ($deviceId === '') continue;

            $player   = $fields['player']['mapValue']['fields']   ?? [];
            $counters = $fields['counters']['mapValue']['fields'] ?? [];
            $meta     = $fields['meta']['mapValue']['fields']     ?? [];

            $sessions  = $this->intFromFirestore($meta['sessions']    ?? null);
            $playSec   = $this->intFromFirestore($meta['playSeconds'] ?? null);
            $lastSeen  = $meta['lastSeen']['timestampValue'] ?? ($meta['lastSeen']['stringValue'] ?? '');

            $missions = 0;
            $moonDone = 0;
            foreach ($counters as $key => $val) {
                if (str_starts_with($key, 'mission_complete.')) {
                    $missions += $this->intFromFirestore($val);
                }
                if (str_starts_with($key, 'moon_descent.')) {
                    $moonDone += $this->intFromFirestore($val);
                }
            }

            foreach ($counters as $key => $val) {
                $n = $this->intFromFirestore($val);
                if (str_starts_with($key, 'seconds.')) {
                    $scene = substr($key, strlen('seconds.'));
                    $sceneSeconds[$scene] = ($sceneSeconds[$scene] ?? 0) + $n;
                } elseif (str_starts_with($key, 'scene.')) {
                    $scene = substr($key, strlen('scene.'));
                    $sceneEnters[$scene] = ($sceneEnters[$scene] ?? 0) + $n;
                }
            }

            $totalDevices++;
            $totalSessions += $sessions;
            $totalSeconds  += $playSec;
            $totalMissions += $missions;
            $moonDescents  += $moonDone;

            $devices[] = [
                'device_id'  => $deviceId,
                'commander'  => $player['commander']['stringValue'] ?? '—',
                'pilot'      => $player['pilot']['stringValue']     ?? '—',
                'location'   => $player['location']['stringValue']  ?? '—',
                'spaceship'  => $player['spaceship']['stringValue'] ?? '—',
                'sessions'   => $sessions,
                'play_hours' => round($playSec / 3600, 2),
                'missions'   => $missions,
                'moon_done'  => $moonDone,
                'last_seen'  => $lastSeen,
                'os'         => $meta['os']['stringValue']         ?? '',
                'platform'   => $meta['platform']['stringValue']   ?? '',
                'version'    => $meta['appVersion']['stringValue'] ?? '',
            ];
        }

        usort($devices, fn($a, $b) => $b['play_hours'] <=> $a['play_hours']);

        $allScenes = array_unique(array_merge(array_keys($sceneSeconds), array_keys($sceneEnters)));
        $topScenes = [];
        foreach ($allScenes as $name) {
            $topScenes[] = [
                'title'   => $name,
                'minutes' => round(($sceneSeconds[$name] ?? 0) / 60, 1),
                'enters'  => $sceneEnters[$name] ?? 0,
            ];
        }
        usort($topScenes, fn($a, $b) => $b['minutes'] <=> $a['minutes']);

        return [
            'total_devices'    => $totalDevices,
            'total_sessions'   => $totalSessions,
            'total_hours'      => round($totalSeconds / 3600, 2),
            'avg_session_min'  => $totalSessions > 0
                ? round(($totalSeconds / 60) / $totalSessions, 1)
                : 0,
            'total_missions'   => $totalMissions,
            'moon_completions' => $moonDescents,
            'top_scenes'       => $topScenes,
            'devices'          => $devices,
        ];
    }

private function fetchAcademyStats(string $projectId, string $token): array
{
    $totalCourses     = 0;
    $totalCourseViews = 0;
    $totalLessons     = 0;
    $totalLessonViews = 0;
    $catalog          = [];

    // ── Source A: space_academy (lessons inside doc as `article` array) ──
    $academyDocs = $this->fetchAllDocuments($projectId, $token, 'space_academy');
    foreach ($academyDocs as $courseDoc) {
        $courseId     = basename($courseDoc['name'] ?? '');
        $courseFields = $courseDoc['fields'] ?? [];
        if ($courseId === '') continue;
        if (!isset($courseFields['coursename'])) continue;

        $courseName  = $courseFields['coursename']['stringValue'] ?? 'Untitled';
        $courseViews = $this->intFromFirestore($courseFields['views'] ?? null);
        $lessonCount = $this->intFromFirestore($courseFields['lessoncount'] ?? null);
        $lessonViews = 0;

        // Lessons that live inside this doc (as a subcollection in console,
        // but stored as `article` blocks inside the lesson docs)
        $lessons = $this->fetchAllDocuments(
            $projectId, $token, "space_academy/{$courseId}/lessons"
        );
        foreach ($lessons as $lessonDoc) {
            $lf = $lessonDoc['fields'] ?? [];
            $lessonViews += $this->intFromFirestore($lf['views'] ?? null)
                          + $this->intFromFirestore($lf['viewCount'] ?? null);
        }

        $totalCourses++;
        $totalCourseViews += $courseViews;
        $totalLessons     += count($lessons) ?: $lessonCount;
        $totalLessonViews += $lessonViews;

        $catalog[] = [
            'course_id'    => $courseId,
            'course_name'  => $courseName,
            'description'  => $courseFields['description']['stringValue'] ?? '',
            'image'        => $courseFields['coverimage']['stringValue']
                           ?? ($courseFields['image']['stringValue'] ?? ''),
            'views'        => $courseViews,
            'lesson_count' => count($lessons) ?: $lessonCount,
            'lesson_views' => $lessonViews,
            'order'        => $this->intFromFirestore($courseFields['order'] ?? null),
            'source'       => 'space_academy',
            'category'     => '',
            'level'        => '',
        ];
    }

    // ── Source B: courses (lessons in courses/{id}/lessons subcollection) ──
    $courseDocs = $this->fetchAllDocuments($projectId, $token, 'courses');
    foreach ($courseDocs as $courseDoc) {
        $courseId     = basename($courseDoc['name'] ?? '');
        $courseFields = $courseDoc['fields'] ?? [];
        if ($courseId === '') continue;
        if (!isset($courseFields['coursename'])) continue;

        $courseName  = $courseFields['coursename']['stringValue'] ?? 'Untitled';
        $courseViews = $this->intFromFirestore($courseFields['views'] ?? null);
        $lessonCount = $this->intFromFirestore($courseFields['lessoncount'] ?? null);

        $lessons     = $this->fetchAllDocuments(
            $projectId, $token, "courses/{$courseId}/lessons"
        );
        $lessonViews = 0;
        foreach ($lessons as $lessonDoc) {
            $lf = $lessonDoc['fields'] ?? [];
            $lessonViews += $this->intFromFirestore($lf['views'] ?? null)
                          + $this->intFromFirestore($lf['viewCount'] ?? null);
        }

        $totalCourses++;
        $totalCourseViews += $courseViews;
        $totalLessons     += count($lessons) ?: $lessonCount;
        $totalLessonViews += $lessonViews;

        $catalog[] = [
            'course_id'    => $courseId,
            'course_name'  => $courseName,
            'description'  => $courseFields['coursedescription']['stringValue'] ?? '',
            'image'        => $courseFields['image']['stringValue'] ?? '',
            'views'        => $courseViews,
            'lesson_count' => count($lessons) ?: $lessonCount,
            'lesson_views' => $lessonViews,
            'order'        => 0,
            'source'       => 'courses',
            'category'     => $courseFields['category']['stringValue']     ?? '',
            'level'        => $courseFields['courseLevel']['stringValue']  ?? '',
        ];
    }

    usort($catalog, fn($a, $b) => $b['views'] <=> $a['views']);

    return [
        'total_courses'      => $totalCourses,
        'total_course_views' => $totalCourseViews,
        'total_lessons'      => $totalLessons,
        'total_lesson_views' => $totalLessonViews,
        'courses'            => $catalog,
    ];
}

    private function fetchActivityLogStats(string $projectId, string $token): array
    {
        $lastActivity = [];
        $overTime = ['labels' => [], 'values' => []];

        try {
            $docs = $this->fetchAllDocuments($projectId, $token, 'activity_logs');

            $buckets = [];
            $startDate = now()->subDays(29)->startOfDay();
            for ($i = 0; $i < 30; $i++) {
                $day = $startDate->copy()->addDays($i)->format('Y-m-d');
                $buckets[$day] = 0;
                $overTime['labels'][] = $day;
            }

            foreach ($docs as $doc) {
                $fields = $doc['fields'] ?? [];
                $userId = $fields['userId']['stringValue']
                    ?? $fields['userid']['stringValue']
                    ?? null;
                $createdAt = $fields['createdAt']['timestampValue']
                    ?? $fields['createdAt']['stringValue']
                    ?? null;

                if ($userId && $createdAt) {
                    $existing = $lastActivity[$userId] ?? null;
                    if (!$existing || strtotime($createdAt) > strtotime($existing)) {
                        $lastActivity[$userId] = $createdAt;
                    }
                }

                if ($createdAt) {
                    $day = date('Y-m-d', strtotime($createdAt));
                    if (isset($buckets[$day])) {
                        $buckets[$day]++;
                    }
                }
            }

            foreach ($overTime['labels'] as $day) {
                $overTime['values'][] = $buckets[$day] ?? 0;
            }
        } catch (\Throwable $e) {
            Log::warning('Activity log fetch failed: ' . $e->getMessage());
        }

        return [$lastActivity, $overTime];
    }

    public function exportExcel(Request $request)
    {
        try {
            $report  = $this->fetchReport($request);
            $payload = $report->getData(true);

            if (!($payload['success'] ?? false)) {
                return response()->json($payload, 500);
            }

            $rows         = $payload['data']['rows']          ?? [];
            $totals       = $payload['data']['totals']        ?? [];
            $videoViews   = $payload['data']['video_views']   ?? [];
            $articleViews = $payload['data']['article_views'] ?? [];
            $gameStats    = $payload['data']['game_stats']    ?? [];
            $academyStats = $payload['data']['academy_stats'] ?? [];

            if (class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
                return $this->exportExcelNative($rows, $totals, $videoViews, $articleViews, $gameStats, $academyStats);
            }

            return $this->exportCsv($rows, $totals, $videoViews, $articleViews, $gameStats, $academyStats);
        } catch (\Throwable $e) {
            Log::error('Excel export failed: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    private function exportExcelNative(array $rows, array $totals, array $videoViews = [], array $articleViews = [], array $gameStats = [], array $academyStats = [])
    {
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Summary');
        $sheet->setCellValue('A1', 'User Activity Report — Summary');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->setCellValue('A3', 'Metric');
        $sheet->setCellValue('B3', 'Total');
        $sheet->getStyle('A3:B3')->getFont()->setBold(true);

        $summaryRows = [
            ['Articles Read',          $totals['articlesRead']      ?? 0],
            ['Total Article Views',    $articleViews['total']       ?? 0],
            ['Facts Read',             $totals['factsRead']         ?? 0],
            ['Videos Watched',         $totals['videosWatched']     ?? 0],
            ['Total Video Views',      $videoViews['total']         ?? 0],
            ['Games Completed',        $totals['gamesCompleted']    ?? 0],
            ['Personalities Viewed',   $totals['personalityview']   ?? 0],
            ['Quizzes Completed',      $totals['quizzesCompleted']  ?? 0],
            ['Cosmic Stars Earned',    $totals['cosmicStars']       ?? 0],
            ['Space Academy XP',       $totals['spaceXp']           ?? 0],
            ['Course Enrollments',     $totals['courseEnrollments'] ?? 0],
            ['Lessons Completed',      $totals['completedLessons']  ?? 0],
            ['Quizzes Completed (course)', $totals['completedQuizzes'] ?? 0],
            ['Courses Completed',      $totals['completedCourses']  ?? 0],
            ['Game Players',           $gameStats['total_devices']    ?? 0],
            ['Game Sessions',          $gameStats['total_sessions']   ?? 0],
            ['Game Hours',             $gameStats['total_hours']      ?? 0],
            ['Game Missions Done',     $gameStats['total_missions']   ?? 0],
            ['Moon Descents',          $gameStats['moon_completions'] ?? 0],
            ['Academy Courses',        $academyStats['total_courses']      ?? 0],
            ['Academy Lessons',        $academyStats['total_lessons']      ?? 0],
            ['Academy Course Views',   $academyStats['total_course_views'] ?? 0],
            ['Academy Lesson Views',   $academyStats['total_lesson_views'] ?? 0],
        ];
        $r = 4;
        foreach ($summaryRows as $row) {
            $sheet->setCellValue('A' . $r, $row[0]);
            $sheet->setCellValue('B' . $r, $row[1]);
            $r++;
        }
        $sheet->getColumnDimension('A')->setWidth(34);
        $sheet->getColumnDimension('B')->setWidth(14);

        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('Per User');
        $headers = [
            'User ID', 'Username', 'Email', 'Role', 'Institution',
            'Articles Read', 'Facts Read', 'Videos Watched',
            'Games Completed', 'Personalities Viewed', 'Quizzes Completed',
            'Cosmic Stars', 'Cosmic Completed', 'Cosmic Total',
            'Space Phase', 'Space XP', 'Space Achievements',
            'Courses Enrolled', 'Lessons Completed', 'Courses Completed',
            'Last Activity', 'Engagement Score',
        ];
        $col = 1;
        foreach ($headers as $h) {
            $sheet2->setCellValueByColumnAndRow($col, 1, $h);
            $col++;
        }
        $sheet2->getStyle('A1:V1')->getFont()->setBold(true);
        $sheet2->freezePane('A2');

        $rowNum = 2;
        foreach ($rows as $r) {
            $prog = $r['progress'] ?? [];
            $sheet2->setCellValueByColumnAndRow(1,  $rowNum, $r['user_id']);
            $sheet2->setCellValueByColumnAndRow(2,  $rowNum, $r['username']);
            $sheet2->setCellValueByColumnAndRow(3,  $rowNum, $r['email']);
            $sheet2->setCellValueByColumnAndRow(4,  $rowNum, $r['role']);
            $sheet2->setCellValueByColumnAndRow(5,  $rowNum, $r['institution']);
            $sheet2->setCellValueByColumnAndRow(6,  $rowNum, $r['activities']['articlesRead']);
            $sheet2->setCellValueByColumnAndRow(7,  $rowNum, $r['activities']['factsRead']);
            $sheet2->setCellValueByColumnAndRow(8,  $rowNum, $r['activities']['videosWatched']);
            $sheet2->setCellValueByColumnAndRow(9,  $rowNum, $r['activities']['gamesCompleted']);
            $sheet2->setCellValueByColumnAndRow(10, $rowNum, $r['activities']['personalityview']);
            $sheet2->setCellValueByColumnAndRow(11, $rowNum, $r['activities']['quizzesCompleted']);
            $sheet2->setCellValueByColumnAndRow(12, $rowNum, $r['cosmic']['stars']);
            $sheet2->setCellValueByColumnAndRow(13, $rowNum, $r['cosmic']['completed_levels']);
            $sheet2->setCellValueByColumnAndRow(14, $rowNum, $r['cosmic']['total_levels']);
            $sheet2->setCellValueByColumnAndRow(15, $rowNum, $r['space']['phase']);
            $sheet2->setCellValueByColumnAndRow(16, $rowNum, $r['space']['xp']);
            $sheet2->setCellValueByColumnAndRow(17, $rowNum, $r['space']['achievements']);
            $sheet2->setCellValueByColumnAndRow(18, $rowNum, $r['courses_enrolled']);
            $sheet2->setCellValueByColumnAndRow(19, $rowNum, $prog['total_completed_lessons'] ?? 0);
            $sheet2->setCellValueByColumnAndRow(20, $rowNum, $prog['completed_courses'] ?? 0);
            $sheet2->setCellValueByColumnAndRow(21, $rowNum, $r['last_activity'] ?? '');
            $sheet2->setCellValueByColumnAndRow(22, $rowNum, $r['engagement_score']);
            $rowNum++;
        }
        for ($i = 1; $i <= 22; $i++) {
            $sheet2->getColumnDimensionByColumn($i)->setAutoSize(true);
        }

        $sheet3 = $spreadsheet->createSheet();
        $sheet3->setTitle('Video Views');
        $sheet3->setCellValue('A1', 'Video Views by Lesson');
        $sheet3->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet3->setCellValue('A3', 'Total Views');
        $sheet3->setCellValue('B3', $videoViews['total'] ?? 0);
        $sheet3->getStyle('A3:B3')->getFont()->setBold(true);

        $vh = ['#', 'Lesson Title', 'Course', 'Lesson ID', 'Views'];
        $col = 1;
        foreach ($vh as $h) {
            $sheet3->setCellValueByColumnAndRow($col, 5, $h);
            $col++;
        }
        $sheet3->getStyle('A5:E5')->getFont()->setBold(true);
        $sheet3->freezePane('A6');

        $rowNum = 6;
        foreach (($videoViews['videos'] ?? []) as $i => $v) {
            $sheet3->setCellValueByColumnAndRow(1, $rowNum, $i + 1);
            $sheet3->setCellValueByColumnAndRow(2, $rowNum, $v['title']);
            $sheet3->setCellValueByColumnAndRow(3, $rowNum, $v['course']);
            $sheet3->setCellValueByColumnAndRow(4, $rowNum, $v['lesson_id']);
            $sheet3->setCellValueByColumnAndRow(5, $rowNum, $v['views']);
            $rowNum++;
        }
        for ($i = 1; $i <= 5; $i++) {
            $sheet3->getColumnDimensionByColumn($i)->setAutoSize(true);
        }

        $sheet4 = $spreadsheet->createSheet();
        $sheet4->setTitle('Article Views');
        $sheet4->setCellValue('A1', 'Article Views');
        $sheet4->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet4->setCellValue('A3', 'Total Views');
        $sheet4->setCellValue('B3', $articleViews['total'] ?? 0);
        $sheet4->getStyle('A3:B3')->getFont()->setBold(true);

        $ah = ['#', 'Title', 'Category', 'Author', 'Views'];
        $col = 1;
        foreach ($ah as $h) {
            $sheet4->setCellValueByColumnAndRow($col, 5, $h);
            $col++;
        }
        $sheet4->getStyle('A5:E5')->getFont()->setBold(true);
        $sheet4->freezePane('A6');

        $rowNum = 6;
        foreach (($articleViews['articles'] ?? []) as $i => $a) {
            $sheet4->setCellValueByColumnAndRow(1, $rowNum, $i + 1);
            $sheet4->setCellValueByColumnAndRow(2, $rowNum, $a['title']);
            $sheet4->setCellValueByColumnAndRow(3, $rowNum, $a['category']);
            $sheet4->setCellValueByColumnAndRow(4, $rowNum, $a['author']);
            $sheet4->setCellValueByColumnAndRow(5, $rowNum, $a['views']);
            $rowNum++;
        }
        for ($i = 1; $i <= 5; $i++) {
            $sheet4->getColumnDimensionByColumn($i)->setAutoSize(true);
        }

        // Game Analytics sheet
        $sheet5 = $spreadsheet->createSheet();
        $sheet5->setTitle('Game Analytics');
        $sheet5->setCellValue('A1', 'Game Telemetry');
        $sheet5->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        $gsSummary = [
            ['Devices',           $gameStats['total_devices']    ?? 0],
            ['Sessions',          $gameStats['total_sessions']   ?? 0],
            ['Hours',             $gameStats['total_hours']      ?? 0],
            ['Avg Session (min)', $gameStats['avg_session_min']  ?? 0],
            ['Missions Done',     $gameStats['total_missions']   ?? 0],
            ['Moon Descents',     $gameStats['moon_completions'] ?? 0],
        ];
        $r = 3;
        foreach ($gsSummary as $row) {
            $sheet5->setCellValue('A' . $r, $row[0]);
            $sheet5->setCellValue('B' . $r, $row[1]);
            $r++;
        }

        $r++;
        $sheet5->setCellValue('A' . $r, 'Top Scenes');
        $sheet5->getStyle('A' . $r)->getFont()->setBold(true);
        $r++;
        $sheet5->setCellValueByColumnAndRow(1, $r, 'Scene');
        $sheet5->setCellValueByColumnAndRow(2, $r, 'Minutes');
        $sheet5->setCellValueByColumnAndRow(3, $r, 'Entries');
        $r++;
        foreach (($gameStats['top_scenes'] ?? []) as $s) {
            $sheet5->setCellValueByColumnAndRow(1, $r, $s['title']);
            $sheet5->setCellValueByColumnAndRow(2, $r, $s['minutes']);
            $sheet5->setCellValueByColumnAndRow(3, $r, $s['enters']);
            $r++;
        }

        $r++;
        $sheet5->setCellValue('A' . $r, 'Devices');
        $sheet5->getStyle('A' . $r)->getFont()->setBold(true);
        $r++;
        $devHeaders = ['Device ID', 'Commander', 'Pilot', 'Location', 'Spaceship', 'Sessions', 'Play Hours', 'Missions', 'Moon Done', 'Last Seen', 'OS', 'Platform', 'Version'];
        $col = 1;
        foreach ($devHeaders as $h) {
            $sheet5->setCellValueByColumnAndRow($col, $r, $h);
            $col++;
        }
        $r++;
        foreach (($gameStats['devices'] ?? []) as $d) {
            $sheet5->setCellValueByColumnAndRow(1,  $r, $d['device_id']);
            $sheet5->setCellValueByColumnAndRow(2,  $r, $d['commander']);
            $sheet5->setCellValueByColumnAndRow(3,  $r, $d['pilot']);
            $sheet5->setCellValueByColumnAndRow(4,  $r, $d['location']);
            $sheet5->setCellValueByColumnAndRow(5,  $r, $d['spaceship']);
            $sheet5->setCellValueByColumnAndRow(6,  $r, $d['sessions']);
            $sheet5->setCellValueByColumnAndRow(7,  $r, $d['play_hours']);
            $sheet5->setCellValueByColumnAndRow(8,  $r, $d['missions']);
            $sheet5->setCellValueByColumnAndRow(9,  $r, $d['moon_done']);
            $sheet5->setCellValueByColumnAndRow(10, $r, $d['last_seen']);
            $sheet5->setCellValueByColumnAndRow(11, $r, $d['os']);
            $sheet5->setCellValueByColumnAndRow(12, $r, $d['platform']);
            $sheet5->setCellValueByColumnAndRow(13, $r, $d['version']);
            $r++;
        }
        for ($i = 1; $i <= 13; $i++) {
            $sheet5->getColumnDimensionByColumn($i)->setAutoSize(true);
        }

        // Academy Catalog sheet
        $sheet6 = $spreadsheet->createSheet();
        $sheet6->setTitle('Academy Catalog');
        $sheet6->setCellValue('A1', 'Space Academy Course Catalog');
        $sheet6->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet6->setCellValue('A3', 'Total Courses');
        $sheet6->setCellValue('B3', $academyStats['total_courses']      ?? 0);
        $sheet6->setCellValue('A4', 'Total Lessons');
        $sheet6->setCellValue('B4', $academyStats['total_lessons']      ?? 0);
        $sheet6->setCellValue('A5', 'Total Course Views');
        $sheet6->setCellValue('B5', $academyStats['total_course_views'] ?? 0);
        $sheet6->setCellValue('A6', 'Total Lesson Views');
        $sheet6->setCellValue('B6', $academyStats['total_lesson_views'] ?? 0);
        $sheet6->getStyle('A3:A6')->getFont()->setBold(true);

        $ach = ['#', 'Course ID', 'Course Name', 'Description', 'Lessons', 'Course Views', 'Lesson Views', 'Order'];
        $col = 1;
        foreach ($ach as $h) {
            $sheet6->setCellValueByColumnAndRow($col, 8, $h);
            $col++;
        }
        $sheet6->getStyle('A8:H8')->getFont()->setBold(true);
        $sheet6->freezePane('A9');

        $rowNum = 9;
        foreach (($academyStats['courses'] ?? []) as $i => $c) {
            $sheet6->setCellValueByColumnAndRow(1, $rowNum, $i + 1);
            $sheet6->setCellValueByColumnAndRow(2, $rowNum, $c['course_id']);
            $sheet6->setCellValueByColumnAndRow(3, $rowNum, $c['course_name']);
            $sheet6->setCellValueByColumnAndRow(4, $rowNum, $c['description']);
            $sheet6->setCellValueByColumnAndRow(5, $rowNum, $c['lesson_count']);
            $sheet6->setCellValueByColumnAndRow(6, $rowNum, $c['views']);
            $sheet6->setCellValueByColumnAndRow(7, $rowNum, $c['lesson_views']);
            $sheet6->setCellValueByColumnAndRow(8, $rowNum, $c['order']);
            $rowNum++;
        }
        for ($i = 1; $i <= 8; $i++) {
            $sheet6->getColumnDimensionByColumn($i)->setAutoSize(true);
        }

        $filename = 'user_activity_report_' . date('Y-m-d_His') . '.xlsx';
        $tmpPath  = storage_path('app/temp/' . $filename);
        if (!is_dir(dirname($tmpPath))) mkdir(dirname($tmpPath), 0755, true);

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save($tmpPath);

        return response()->download($tmpPath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private function exportCsv(array $rows, array $totals, array $videoViews = [], array $articleViews = [], array $gameStats = [], array $academyStats = [])
    {
        $filename = 'user_activity_report_' . date('Y-m-d_His') . '.csv';
        $handle   = fopen('php://temp', 'r+');

        fputcsv($handle, ['User Activity Report — Summary']);
        fputcsv($handle, ['Metric', 'Total']);
        fputcsv($handle, ['Articles Read',        $totals['articlesRead']      ?? 0]);
        fputcsv($handle, ['Total Article Views',  $articleViews['total']       ?? 0]);
        fputcsv($handle, ['Facts Read',           $totals['factsRead']         ?? 0]);
        fputcsv($handle, ['Videos Watched',       $totals['videosWatched']     ?? 0]);
        fputcsv($handle, ['Total Video Views',    $videoViews['total']         ?? 0]);
        fputcsv($handle, ['Games Completed',      $totals['gamesCompleted']    ?? 0]);
        fputcsv($handle, ['Personalities Viewed', $totals['personalityview']   ?? 0]);
        fputcsv($handle, ['Quizzes Completed',    $totals['quizzesCompleted']  ?? 0]);
        fputcsv($handle, ['Cosmic Stars Earned',  $totals['cosmicStars']       ?? 0]);
        fputcsv($handle, ['Space Academy XP',     $totals['spaceXp']           ?? 0]);
        fputcsv($handle, ['Course Enrollments',   $totals['courseEnrollments'] ?? 0]);
        fputcsv($handle, ['Lessons Completed',    $totals['completedLessons']  ?? 0]);
        fputcsv($handle, ['Quizzes Completed (course)', $totals['completedQuizzes'] ?? 0]);
        fputcsv($handle, ['Courses Completed',    $totals['completedCourses']  ?? 0]);
        fputcsv($handle, ['Game Players',         $gameStats['total_devices']    ?? 0]);
        fputcsv($handle, ['Game Sessions',        $gameStats['total_sessions']   ?? 0]);
        fputcsv($handle, ['Game Hours',           $gameStats['total_hours']      ?? 0]);
        fputcsv($handle, ['Game Missions Done',   $gameStats['total_missions']   ?? 0]);
        fputcsv($handle, ['Moon Descents',        $gameStats['moon_completions'] ?? 0]);
        fputcsv($handle, ['Academy Courses',      $academyStats['total_courses']      ?? 0]);
        fputcsv($handle, ['Academy Lessons',      $academyStats['total_lessons']      ?? 0]);
        fputcsv($handle, ['Academy Course Views', $academyStats['total_course_views'] ?? 0]);
        fputcsv($handle, ['Academy Lesson Views', $academyStats['total_lesson_views'] ?? 0]);

        fputcsv($handle, []);
        fputcsv($handle, ['Per-User Breakdown']);
        fputcsv($handle, [
            'User ID', 'Username', 'Email', 'Role', 'Institution',
            'Articles Read', 'Facts Read', 'Videos Watched',
            'Games Completed', 'Personalities Viewed', 'Quizzes Completed',
            'Cosmic Stars', 'Cosmic Completed', 'Cosmic Total',
            'Space Phase', 'Space XP', 'Space Achievements',
            'Courses Enrolled', 'Lessons Completed', 'Courses Completed',
            'Last Activity', 'Engagement Score',
        ]);

        foreach ($rows as $r) {
            $prog = $r['progress'] ?? [];
            fputcsv($handle, [
                $r['user_id'], $r['username'], $r['email'], $r['role'], $r['institution'],
                $r['activities']['articlesRead'], $r['activities']['factsRead'],
                $r['activities']['videosWatched'], $r['activities']['gamesCompleted'],
                $r['activities']['personalityview'], $r['activities']['quizzesCompleted'],
                $r['cosmic']['stars'], $r['cosmic']['completed_levels'], $r['cosmic']['total_levels'],
                $r['space']['phase'], $r['space']['xp'], $r['space']['achievements'],
                $r['courses_enrolled'],
                $prog['total_completed_lessons'] ?? 0,
                $prog['completed_courses'] ?? 0,
                $r['last_activity'] ?? '', $r['engagement_score'],
            ]);
        }

        fputcsv($handle, []);
        fputcsv($handle, ['Video Views by Lesson']);
        fputcsv($handle, ['#', 'Lesson Title', 'Course', 'Lesson ID', 'Views']);
        foreach (($videoViews['videos'] ?? []) as $i => $v) {
            fputcsv($handle, [$i + 1, $v['title'], $v['course'], $v['lesson_id'], $v['views']]);
        }

        fputcsv($handle, []);
        fputcsv($handle, ['Article Views']);
        fputcsv($handle, ['#', 'Title', 'Category', 'Author', 'Views']);
        foreach (($articleViews['articles'] ?? []) as $i => $a) {
            fputcsv($handle, [$i + 1, $a['title'], $a['category'], $a['author'], $a['views']]);
        }

        fputcsv($handle, []);
        fputcsv($handle, ['Game Analytics']);
        fputcsv($handle, ['Metric', 'Value']);
        fputcsv($handle, ['Devices',           $gameStats['total_devices']    ?? 0]);
        fputcsv($handle, ['Sessions',          $gameStats['total_sessions']   ?? 0]);
        fputcsv($handle, ['Hours',             $gameStats['total_hours']      ?? 0]);
        fputcsv($handle, ['Avg Session (min)', $gameStats['avg_session_min']  ?? 0]);
        fputcsv($handle, ['Missions Done',     $gameStats['total_missions']   ?? 0]);
        fputcsv($handle, ['Moon Descents',     $gameStats['moon_completions'] ?? 0]);
        fputcsv($handle, []);
        fputcsv($handle, ['Top Scenes']);
        fputcsv($handle, ['Scene', 'Minutes', 'Entries']);
        foreach (($gameStats['top_scenes'] ?? []) as $s) {
            fputcsv($handle, [$s['title'], $s['minutes'], $s['enters']]);
        }
        fputcsv($handle, []);
        fputcsv($handle, ['Devices']);
        fputcsv($handle, ['Device ID', 'Commander', 'Pilot', 'Location', 'Spaceship', 'Sessions', 'Play Hours', 'Missions', 'Moon Done', 'Last Seen', 'OS', 'Platform', 'Version']);
        foreach (($gameStats['devices'] ?? []) as $d) {
            fputcsv($handle, [
                $d['device_id'], $d['commander'], $d['pilot'], $d['location'], $d['spaceship'],
                $d['sessions'], $d['play_hours'], $d['missions'], $d['moon_done'],
                $d['last_seen'], $d['os'], $d['platform'], $d['version'],
            ]);
        }

        fputcsv($handle, []);
        fputcsv($handle, ['Space Academy Catalog']);
        fputcsv($handle, ['Metric', 'Value']);
        fputcsv($handle, ['Total Courses',      $academyStats['total_courses']      ?? 0]);
        fputcsv($handle, ['Total Lessons',      $academyStats['total_lessons']      ?? 0]);
        fputcsv($handle, ['Total Course Views', $academyStats['total_course_views'] ?? 0]);
        fputcsv($handle, ['Total Lesson Views', $academyStats['total_lesson_views'] ?? 0]);
        fputcsv($handle, []);
        fputcsv($handle, ['#', 'Course ID', 'Course Name', 'Description', 'Lessons', 'Course Views', 'Lesson Views', 'Order']);
        foreach (($academyStats['courses'] ?? []) as $i => $c) {
            fputcsv($handle, [
                $i + 1, $c['course_id'], $c['course_name'], $c['description'],
                $c['lesson_count'], $c['views'], $c['lesson_views'], $c['order'],
            ]);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return response($csv, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    public function exportPdf(Request $request)
    {
        try {
            $report  = $this->fetchReport($request);
            $payload = $report->getData(true);

            if (!($payload['success'] ?? false)) {
                return response()->json($payload, 500);
            }

            $data = $payload['data'];
            $html = view('admin.user-activities.pdf', ['data' => $data])->render();

            if (class_exists(\Dompdf\Dompdf::class)) {
                $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => true, 'defaultFont' => 'DejaVu Sans']);
                $dompdf->loadHtml($html);
                $dompdf->setPaper('A4', 'landscape');
                $dompdf->render();

                $filename = 'user_activity_report_' . date('Y-m-d_His') . '.pdf';
                return response($dompdf->output(), 200, [
                    'Content-Type'        => 'application/pdf',
                    'Content-Disposition' => 'attachment; filename="' . $filename . '"',
                ]);
            }

            return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
        } catch (\Throwable $e) {
            Log::error('PDF export failed: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }
}
