<?php
namespace App\Services\Widgets;

use App\Services\WidgetInterface;
use App\Services\BasecampOAuthService;

class BasecampWidget implements WidgetInterface {
    private $oauthService;
    private $config;
    private $db;

    public function __construct($config = null, $database = null, $oauthService = null) {
        global $appConfig, $dashboardDB;
        
        $this->config = $config ?? $appConfig;
        $this->db = $database ?? $dashboardDB;
        
        if ($oauthService) {
            $this->oauthService = $oauthService;
        } else {
            try {
                $this->oauthService = new BasecampOAuthService($this->config, $this->db);
            } catch (\Exception $e) {
                error_log("Failed to initialize BasecampOAuthService: " . $e->getMessage());
                $this->oauthService = null;
            }
        }
    }

    public function getName(): string {
        return 'widget-basecamp';
    }
    
    public function getDisplayName(): string {
        return 'Basecamp';
    }

    public function getData($forceRefresh = false): array {
        $userId = $_SESSION['user_id'] ?? null;
        $cacheTimeout = 600; // 10 minutes in seconds
        $widgetName = 'basecamp';
        
        
        if (!$userId) {
            return $this->getUnauthenticatedResponse();
        }

        // Check cache first (unless forcing refresh)
        if (!$forceRefresh) {
            $cache = $this->db->getWidgetCache($userId, $widgetName);
            if ($cache) {
                $cacheAge = time() - strtotime($cache['last_updated']);
                $isFresh = $cacheAge < $cacheTimeout;
                
                if ($isFresh) {
                    // Return fresh cached data immediately
                    
                    // Mark as cached
                    $cachedData = $cache['content'];
                    $cachedData['_cached'] = true;
                    $cachedData['_cache_age'] = $cacheAge;
                    return $cachedData;
                } else {
                    // Return stale data immediately, but mark it as stale
                    
                    $cachedData = $cache['content'];
                    $cachedData['_cached'] = true;
                    $cachedData['_stale'] = true;
                    $cachedData['_cache_age'] = $cacheAge;
                    
                    // Trigger background refresh (don't wait for it)
                    $this->refreshCacheInBackground($userId);
                    
                    return $cachedData;
                }
            }
        }

        // No cache or force refresh - fetch fresh data
        return $this->fetchFreshData($userId);
    }
    
    /**
     * Fetch fresh data from Basecamp API
     */
    private function fetchFreshData($userId): array {
        if (!$this->oauthService) {
            return $this->getErrorResponse('OAuth service not configured');
        }

        $accessToken = $this->oauthService->getAccessToken($userId);
        
        
        if (!$accessToken) {
            return $this->getNotConnectedResponse();
        }

        try {
            $authorization = $this->oauthService->getAuthorization($accessToken);
            
            
            if (!$authorization || !isset($authorization['accounts'])) {
                return $this->getErrorResponse('Failed to get Basecamp authorization');
            }

            // Get ALL Basecamp 3/4 accounts, not just one
            $bc3Accounts = $this->getBasecampAccounts($authorization['accounts']);
            
            
            if (empty($bc3Accounts)) {
                return $this->getErrorResponse('No Basecamp 3/4 accounts found');
            }

            // Get current user's Basecamp ID and email from authorization
            // Note: User IDs can differ between authorization and todos, so we match by email
            $currentUserId = $authorization['identity']['id'] ?? null;
            $currentUserEmail = strtolower(trim($authorization['identity']['email_address'] ?? ''));
            

            // Process each account
            $accountsData = [];
            foreach ($bc3Accounts as $account) {
                $accountId = $account['id'];
                $baseUrl = $account['href'];

            $projects = $this->fetchProjects($accessToken, $accountId);
                
                
                // Fetch time entries for all projects in parallel
                $this->fetchProjectTimeTotalsParallel($accessToken, $accountId, $projects);
                
                $todos = $this->fetchTodosFromProjects($accessToken, $accountId, $projects, $currentUserId, $currentUserEmail);
                

                $accountsData[] = [
                    'id' => $accountId,
                    'name' => $account['name'],
                    'href' => $baseUrl,
                    'projects' => $projects,
                    'todos' => $todos
                ];
            }

            $result = [
                'connected' => true,
                'identity' => [
                    'name' => trim(($authorization['identity']['first_name'] ?? '') . ' ' . ($authorization['identity']['last_name'] ?? '')),
                    'email' => $authorization['identity']['email_address'] ?? ''
                ],
                'accounts' => $accountsData,
                'auth_url' => '/oauth/basecamp/authorize',
                'widget_info' => [
                    'name' => 'Basecamp',
                    'description' => 'View your Basecamp todos and projects',
                    'icon' => '<svg fill="currentColor" width="800px" height="800px" viewBox="0 0 24 24" role="img" xmlns="http://www.w3.org/2000/svg"><path d="M12.652 22.453c-4.033 0-7.575-1.554-10.244-4.495a1.11 1.11 0 0 1-.22-1.133c.701-1.889 2.594-6.281 5.021-6.295h.013c1.219 0 2.13.965 2.864 1.741.22.232.555.587.782.761.566-.559 1.678-2.416 2.542-4.278a1.112 1.112 0 0 1 2.017.936c-2.621 5.65-4.019 5.65-4.478 5.65-1.022 0-1.762-.784-2.479-1.542-.32-.339-.988-1.045-1.248-1.045-.567.095-1.809 2.053-2.697 4.204 2.193 2.172 4.923 3.272 8.127 3.272 4.395 0 7.683-1.196 9.1-3.295-.49-5.585-3.565-13.163-9.1-13.163-4.686 0-8.216 3.264-10.492 9.7a1.112 1.112 0 0 1-2.096-.74C2.688 5.308 6.923 1.546 12.652 1.546c7.482 0 10.93 9.561 11.345 15.588a1.115 1.115 0 0 1-.145.631c-1.74 3.023-5.718 4.687-11.2 4.687z"/></svg>'
                ]
            ];
            
            
            
            // Store in cache
            $this->db->setWidgetCache($userId, 'basecamp', $result);
            
            // Mark as fresh (not cached)
            $result['_cached'] = false;
            
            return $result;
        } catch (\Exception $e) {
            error_log("Basecamp widget error: " . $e->getMessage());
            return $this->getErrorResponse($e->getMessage());
        }
    }
    
    /**
     * Refresh cache in background (non-blocking)
     * This is called when stale data is returned
     */
    private function refreshCacheInBackground($userId) {
        // Delete the cache so next request will fetch fresh
        // In a production environment, you might use a job queue here
        $this->db->deleteWidgetCache($userId, 'basecamp');
        
    }

    /**
     * Get ALL Basecamp 3/4 accounts (not just the first one)
     */
    private function getBasecampAccounts($accounts) {
        $bc3Accounts = [];
        foreach ($accounts as $account) {
            if ($account['product'] === 'bc3') {
                $bc3Accounts[] = $account;
            }
        }
        return $bc3Accounts;
    }

    private function fetchProjects($accessToken, $accountId) {
        $url = "https://3.basecampapi.com/{$accountId}/projects.json";
        $response = $this->makeApiRequest($url, $accessToken);
        
        if (!$response) {
            return [];
        }

        $projects = [];
        foreach ($response as $project) {
            // Get todoset ID from project's dock array (per API docs)
            $todosetUrl = null;
            $todosetId = null;
            if (isset($project['dock']) && is_array($project['dock'])) {
                foreach ($project['dock'] as $dockItem) {
                    if (isset($dockItem['name']) && $dockItem['name'] === 'todoset' && isset($dockItem['url'])) {
                        $todosetUrl = $dockItem['url'];
                        // Extract todoset ID from URL: /buckets/{project_id}/todosets/{todoset_id}.json
                        if (preg_match('/\/todosets\/(\d+)\.json$/', $todosetUrl, $matches)) {
                            $todosetId = $matches[1];
                        }
                        break;
                    }
                }
            }
            
            $projects[] = [
                'id' => $project['id'],
                'name' => $project['name'],
                'description' => $project['description'] ?? '',
                'status' => $project['status'] ?? 'active',
                'url' => $project['app_url'] ?? '',
                'todoset_id' => $todosetId,
                'todoset_url' => $todosetUrl
            ];
        }

        // Return all projects (no limit)
        return $projects;
    }

    private function fetchTodosFromProjects($accessToken, $accountId, $projects, $currentUserId = null, $currentUserEmail = null) {
        $allTodos = [];
        $maxTodosReached = false;
        
        // First, try to fetch all recordings (todolists) for all projects in parallel
        // This is the fastest path when available
        $recordingsUrls = [];
        $projectMap = [];
        foreach ($projects as $index => $project) {
            $recordingsUrl = "https://3.basecampapi.com/{$accountId}/buckets/{$project['id']}/recordings.json?type=Todolist";
            $recordingsUrls[$index] = $recordingsUrl;
            $projectMap[$index] = $project;
        }
        
        // Fetch all recordings in parallel
        $recordingsResults = $this->makeParallelApiRequests($recordingsUrls, $accessToken);
        
        // Collect all todolists with their project info
        $allTodolists = [];
        foreach ($recordingsResults as $index => $result) {
            if ($result && isset($result['data']) && is_array($result['data']) && !empty($result['data'])) {
                $project = $projectMap[$index];
                foreach ($result['data'] as $todolist) {
                    if (isset($todolist['todos_url'])) {
                        $allTodolists[] = [
                            'todolist' => $todolist,
                            'project' => $project
                        ];
                    }
                }
            }
        }
        
        
        // If we got todolists from recordings, fetch all todos in parallel
        if (!empty($allTodolists)) {
            $todosUrls = [];
            $todolistMap = [];
            foreach ($allTodolists as $index => $item) {
                $todosUrls[$index] = $item['todolist']['todos_url'];
                $todolistMap[$index] = $item;
            }
            
            // Fetch all todos in parallel
            $todosResults = $this->makeParallelApiRequests($todosUrls, $accessToken);
            
            
            // Process all todos
            foreach ($todosResults as $index => $result) {
                if (!$result || !isset($result['data']) || !is_array($result['data'])) {
                    continue;
                }
                
                $item = $todolistMap[$index];
                $project = $item['project'];
                $todolist = $item['todolist'];
                $todos = $result['data'];
                
                foreach ($todos as $todo) {
                    // Check completion status
                    $isCompleted = false;
                    if (isset($todo['completed']) && $todo['completed'] === true) {
                        $isCompleted = true;
                    } elseif (isset($todo['completed_at']) && !empty($todo['completed_at'])) {
                        $isCompleted = true;
                    }
                    
                    // Check if todo is assigned to current user
                    $isAssignedToUser = false;
                    if ($currentUserEmail !== '' || $currentUserId !== null) {
                        if (isset($todo['assignees']) && is_array($todo['assignees'])) {
                            if (empty($todo['assignees'])) {
                                $isAssignedToUser = true;
                            } else {
                                foreach ($todo['assignees'] as $assignee) {
                                    $matchesId = $currentUserId !== null && isset($assignee['id']) && $assignee['id'] == $currentUserId;
                                    $matchesEmail = $currentUserEmail !== '' && isset($assignee['email_address']) && strtolower(trim($assignee['email_address'])) === $currentUserEmail;
                                    if ($matchesId || $matchesEmail) {
                                        $isAssignedToUser = true;
                                        break;
                                    }
                                }
                            }
                        } else {
                            $isAssignedToUser = true;
                        }
                    } else {
                        $isAssignedToUser = true;
                    }
                    
                    if (!$isCompleted && $isAssignedToUser) {
                        $allTodos[] = [
                            'id' => $todo['id'],
                            'content' => $todo['content'] ?? $todo['title'] ?? '',
                            'completed' => false,
                            'project' => $project['name'],
                            'project_id' => $project['id'],
                            'list' => $todolist['name'] ?? $todolist['title'] ?? '',
                            'due_on' => $todo['due_on'] ?? null,
                            'url' => $todo['app_url'] ?? ''
                        ];
                    }
                }
            }
            
            // Sort and return if we got todos from recordings path
            if (!empty($allTodos)) {
                usort($allTodos, function($a, $b) {
                    if ($a['due_on'] && $b['due_on']) {
                        return strcmp($a['due_on'], $b['due_on']);
                    }
                    return $a['due_on'] ? -1 : 1;
                });
                return $allTodos;
            }
        }
        
        // Fallback to sequential processing for projects that don't support recordings endpoint
        // Process all projects (no limit)
        foreach ($projects as $project) {
            if ($maxTodosReached) {
                break;
            }
            
            // Get todoset using the todoset ID from project's dock (per API docs)
            $todoset = null;
            if (!empty($project['todoset_id'])) {
                $todosetUrl = "https://3.basecampapi.com/{$accountId}/buckets/{$project['id']}/todosets/{$project['todoset_id']}.json";
                $todoset = $this->makeApiRequest($todosetUrl, $accessToken);
                
            }
            
            // Use todoset from dock if available
            $todosetsArray = [];
            if ($todoset && isset($todoset['todolists_url'])) {
                $todosetsArray = [$todoset];
            } else {
                // Fallback: try old endpoint if no todoset from dock
            $url = "https://3.basecampapi.com/{$accountId}/buckets/{$project['id']}/todosets.json";
            $todosets = $this->makeApiRequest($url, $accessToken);
                
                
                // Handle different response structures
                if (is_array($todosets) && !empty($todosets)) {
                    $todosetsArray = $todosets;
                } elseif ($todosets && is_array($todosets)) {
                    $todosetsArray = [$todosets];
                }
            }
            
            // If no todosets found, try using recordings endpoint
            if (empty($todosetsArray)) {
                // Try alternative: use recordings endpoint to get all todolists of type Todolist
                $recordingsUrl = "https://3.basecampapi.com/{$accountId}/buckets/{$project['id']}/recordings.json?type=Todolist";
                $todolists = $this->makeApiRequest($recordingsUrl, $accessToken);
                
                
                if ($todolists && is_array($todolists) && !empty($todolists)) {
                    // Process todolists directly (skip todosets layer)
                    // Process all todolists (no limit)
                    foreach ($todolists as $todolist) {
                        if (!isset($todolist['todos_url'])) {
                            continue;
                        }

                        // Use todos_url - API returns only active, pending (incomplete) todos by default (per todos.md)
                        $todosUrl = $todolist['todos_url'];
                        $todos = $this->makeApiRequest($todosUrl, $accessToken);
                        
                        
                        if (!$todos || !is_array($todos)) {
                continue;
                        }

                        foreach ($todos as $todo) {
                            // Check completion status - Basecamp API uses 'completed' boolean or 'completed_at' timestamp
                            $isCompleted = false;
                            if (isset($todo['completed']) && $todo['completed'] === true) {
                                $isCompleted = true;
                            } elseif (isset($todo['completed_at']) && !empty($todo['completed_at'])) {
                                $isCompleted = true;
                            }
                            
                            // Check if todo is assigned to current user or has no assignees
                            // Match by email address since user IDs can differ between authorization and todos
                            $isAssignedToUser = false;
                            if ($currentUserEmail !== '' || $currentUserId !== null) {
                                if (isset($todo['assignees']) && is_array($todo['assignees'])) {
                                    if (empty($todo['assignees'])) {
                                        // Unassigned todos - show them
                                        $isAssignedToUser = true;
                                    } else {
                                        // Check if current user is in assignees (by email or ID)
                                        foreach ($todo['assignees'] as $assignee) {
                                            $matchesId = $currentUserId !== null && isset($assignee['id']) && $assignee['id'] == $currentUserId;
                                            $matchesEmail = $currentUserEmail !== '' && isset($assignee['email_address']) && strtolower(trim($assignee['email_address'])) === $currentUserEmail;
                                            if ($matchesId || $matchesEmail) {
                                                $isAssignedToUser = true;
                                                break;
                                            }
                                        }
                                    }
                                } else {
                                    // No assignees array - treat as unassigned, show it
                                    $isAssignedToUser = true;
                                }
                            } else {
                                // If no user ID or email, include all todos (backward compatibility)
                                $isAssignedToUser = true;
                            }
                            
                            
                            // Only include incomplete todos assigned to current user (or unassigned)
                            if (!$isCompleted && $isAssignedToUser) {
                                $allTodos[] = [
                                    'id' => $todo['id'],
                                    'content' => $todo['content'] ?? $todo['title'] ?? '',
                                    'completed' => false,
                                    'project' => $project['name'],
                                    'project_id' => $project['id'],
                                    'list' => $todolist['name'] ?? $todolist['title'] ?? '',
                                    'due_on' => $todo['due_on'] ?? null,
                                    'url' => $todo['app_url'] ?? ''
                                ];
                            }
                        }
                    }
                    
                    if (count($allTodos) >= 20) {
                        $maxTodosReached = true;
                        break;
                    }
                    continue; // Skip the todosets processing below
                }
            }
            
            if ($maxTodosReached) {
                break;
            }

            foreach ($todosetsArray as $todoset) {
                if (!isset($todoset['todolists_url'])) {
                    continue;
                }

                $todolists = $this->makeApiRequest($todoset['todolists_url'], $accessToken);
                
                
                if (!$todolists || !is_array($todolists)) {
                    continue;
                }

                // Process all todolists (no limit)
                foreach ($todolists as $todolist) {
                    if (!isset($todolist['todos_url'])) {
                        continue;
                    }

                    // Use todos_url - API returns only active, pending (incomplete) todos by default (per todos.md)
                    $todosUrl = $todolist['todos_url'];
                    $todos = $this->makeApiRequest($todosUrl, $accessToken);
                    
                    
                    if (!$todos || !is_array($todos)) {
                        continue;
                    }

                    foreach ($todos as $todo) {
                        // Check completion status - Basecamp API uses 'completed' boolean or 'completed_at' timestamp
                        $isCompleted = false;
                        if (isset($todo['completed']) && $todo['completed'] === true) {
                            $isCompleted = true;
                        } elseif (isset($todo['completed_at']) && !empty($todo['completed_at'])) {
                            $isCompleted = true;
                        }
                        
                        // Check if todo is assigned to current user or has no assignees
                        // Match by email address since user IDs can differ between authorization and todos
                        $isAssignedToUser = false;
                        if ($currentUserEmail !== '' || $currentUserId !== null) {
                            if (isset($todo['assignees']) && is_array($todo['assignees'])) {
                                if (empty($todo['assignees'])) {
                                    // Unassigned todos - show them
                                    $isAssignedToUser = true;
                                } else {
                                    // Check if current user is in assignees (by email or ID)
                                    foreach ($todo['assignees'] as $assignee) {
                                        $matchesId = $currentUserId !== null && isset($assignee['id']) && $assignee['id'] == $currentUserId;
                                        $matchesEmail = $currentUserEmail !== '' && isset($assignee['email_address']) && strtolower(trim($assignee['email_address'])) === $currentUserEmail;
                                        if ($matchesId || $matchesEmail) {
                                            $isAssignedToUser = true;
                                            break;
                                        }
                                    }
                                }
                            } else {
                                // No assignees array - treat as unassigned, show it
                                $isAssignedToUser = true;
                            }
                        } else {
                            // If no user ID or email, include all todos (backward compatibility)
                            $isAssignedToUser = true;
                        }
                        
                        
                        // Only include incomplete todos assigned to current user (or unassigned)
                        if (!$isCompleted && $isAssignedToUser) {
                        $allTodos[] = [
                            'id' => $todo['id'],
                            'content' => $todo['content'] ?? $todo['title'] ?? '',
                                'completed' => false,
                            'project' => $project['name'],
                            'project_id' => $project['id'],
                            'list' => $todolist['name'] ?? $todolist['title'] ?? '',
                            'due_on' => $todo['due_on'] ?? null,
                            'url' => $todo['app_url'] ?? ''
                        ];
                        }
                    }
                }
            }

            // Removed limit - collect all todos
            // Note: We still limit to prevent excessive API calls, but increase the limit significantly
            if (count($allTodos) >= 100) {
                $maxTodosReached = true;
                break;
            }
        }

        usort($allTodos, function($a, $b) {
            if ($a['due_on'] && $b['due_on']) {
                return strcmp($a['due_on'], $b['due_on']);
            }
            return $a['due_on'] ? -1 : 1;
        });

        // Return all todos (no limit, or very high limit)
        return $allTodos;
    }

    /**
     * Fetch total hours for all projects in parallel
     * Updates projects array with total_hours field
     * @param string $accessToken
     * @param int $accountId
     * @param array &$projects Projects array passed by reference
     */
    private function fetchProjectTimeTotalsParallel($accessToken, $accountId, array &$projects) {
        if (empty($projects)) {
            return;
        }

        // Prepare all URLs for parallel requests
        $urls = [];
        $projectIds = [];
        foreach ($projects as $index => $project) {
            $url = "https://3.basecampapi.com/{$accountId}/buckets/{$project['id']}/time_entries.json";
            $urls[$index] = $url;
            $projectIds[$index] = $project['id'];
        }

        // Execute all requests in parallel
        $results = $this->makeParallelApiRequests($urls, $accessToken);

        // Process results and set total_hours for each project
        foreach ($results as $index => $response) {
            $totalHours = 0;
            
            if ($response && isset($response['data']) && is_array($response['data'])) {
                foreach ($response['data'] as $entry) {
                    if (isset($entry['hours'])) {
                        $totalHours += floatval($entry['hours']);
                    }
                }
            }
            
            // Find and update the project in the array
            $projectId = $projectIds[$index];
            foreach ($projects as &$project) {
                if ($project['id'] == $projectId) {
                    $project['total_hours'] = round($totalHours, 1);
                    
                    break;
                }
            }
            unset($project);
        }
    }

    /**
     * Make multiple API requests in parallel using curl_multi_exec
     * Returns array of responses keyed by the same keys as $urls
     */
    private function makeParallelApiRequests($urls, $accessToken) {
        if (empty($urls)) {
            return [];
        }

        $multiHandle = curl_multi_init();
        $handles = [];
        $results = [];

        // Initialize all curl handles
        foreach ($urls as $key => $url) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Authorization: Bearer ' . $accessToken,
                'User-Agent: Dashboard by Intention (https://dash.byintention.co)'
            ]);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);
            
            $handles[$key] = $ch;
            curl_multi_add_handle($multiHandle, $ch);
        }

        // Execute all requests in parallel
        $running = null;
        do {
            curl_multi_exec($multiHandle, $running);
            curl_multi_select($multiHandle);
        } while ($running > 0);

        // Collect results
        foreach ($handles as $key => $ch) {
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $response = curl_multi_getcontent($ch);
            
            if ($httpCode === 200) {
                $data = json_decode($response, true);
                $results[$key] = [
                    'success' => true,
                    'data' => $data,
                    'httpCode' => $httpCode
                ];
            } else {
                // Time tracking not enabled (404) or other error - return empty
                $results[$key] = [
                    'success' => false,
                    'data' => null,
                    'httpCode' => $httpCode
                ];
            }
            
            curl_multi_remove_handle($multiHandle, $ch);
            curl_close($ch);
        }

        curl_multi_close($multiHandle);

        return $results;
    }

    private function makeApiRequest($url, $accessToken) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $accessToken,
            'User-Agent: Dashboard by Intention (https://dash.byintention.co)'
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            error_log("Basecamp API request failed: HTTP $httpCode - URL: $url");
            return null;
        }

        return json_decode($response, true);
    }

    private function getUnauthenticatedResponse() {
        return [
            'connected' => false,
            'accounts' => [],
            'error' => 'User not authenticated',
            'widget_info' => [
                'name' => 'Basecamp',
                'description' => 'View your Basecamp todos and projects',
                'icon' => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25ZM6.75 12h.008v.008H6.75V12Zm0 3h.008v.008H6.75V15Zm0 3h.008v.008H6.75V18Z"/></svg>'
            ]
        ];
    }

    private function getNotConnectedResponse() {
        return [
            'connected' => false,
            'needs_auth' => true,
            'accounts' => [],
            'auth_url' => '/oauth/basecamp/authorize',
            'widget_info' => [
                'name' => 'Basecamp',
                'description' => 'View your Basecamp todos and projects',
                'icon' => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25ZM6.75 12h.008v.008H6.75V12Zm0 3h.008v.008H6.75V15Zm0 3h.008v.008H6.75V18Z"/></svg>'
            ]
        ];
    }

    private function getErrorResponse($message) {
        return [
            'connected' => false,
            'accounts' => [],
            'error' => $message,
            'widget_info' => [
                'name' => 'Basecamp',
                'description' => 'View your Basecamp todos and projects',
                'icon' => '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25ZM6.75 12h.008v.008H6.75V12Zm0 3h.008v.008H6.75V15Zm0 3h.008v.008H6.75V18Z"/></svg>'
            ]
        ];
    }
}
