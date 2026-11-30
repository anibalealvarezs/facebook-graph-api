<?php

    namespace Anibalealvarezs\FacebookGraphApi;

    use Anibalealvarezs\ApiSkeleton\Clients\BearerTokenClient;
    use Anibalealvarezs\FacebookGraphApi\Enums\AdAccountPermission;
    use Anibalealvarezs\FacebookGraphApi\Enums\AdField;
    use Anibalealvarezs\FacebookGraphApi\Enums\AdPermission;
    use Anibalealvarezs\FacebookGraphApi\Enums\AdsetField;
    use Anibalealvarezs\FacebookGraphApi\Enums\AdsetPermission;
    use Anibalealvarezs\FacebookGraphApi\Enums\CampaignField;
    use Anibalealvarezs\FacebookGraphApi\Enums\CampaignPermission;
    use Anibalealvarezs\FacebookGraphApi\Enums\CreativeField;
    use Anibalealvarezs\FacebookGraphApi\Enums\CreativePermission;
    use Anibalealvarezs\FacebookGraphApi\Enums\InstagramMediaField;
    use Anibalealvarezs\FacebookGraphApi\Enums\MediaProductType;
    use Anibalealvarezs\FacebookGraphApi\Enums\MediaType;
    use Anibalealvarezs\FacebookGraphApi\Enums\MetricBreakdown;
    use Anibalealvarezs\FacebookGraphApi\Enums\Metrics\MetricGroup;
    use Anibalealvarezs\FacebookGraphApi\Enums\MetricPeriod;
    use Anibalealvarezs\FacebookGraphApi\Enums\Metrics\Metric;
    use Anibalealvarezs\FacebookGraphApi\Enums\Metrics\InstagramAccountMetric;
    use Anibalealvarezs\FacebookGraphApi\Enums\Metrics\MarketingMetric;
    use Anibalealvarezs\FacebookGraphApi\Enums\MetricTimeframe;
    use Anibalealvarezs\FacebookGraphApi\Enums\MetricType;
    use Anibalealvarezs\FacebookGraphApi\Enums\PagePermission;
    use Anibalealvarezs\FacebookGraphApi\Support\FacebookErrorClassifier;
    use Anibalealvarezs\FacebookGraphApi\Support\FacebookInsightMetricGuard;
    use Anibalealvarezs\FacebookGraphApi\Enums\FacebookPostField;
    use Anibalealvarezs\FacebookGraphApi\Enums\FacebookPostPermission;
    use Anibalealvarezs\FacebookGraphApi\Enums\TokenSample;
    use Anibalealvarezs\FacebookGraphApi\Enums\MetricSet;
    use Anibalealvarezs\FacebookGraphApi\Enums\UserPermission;
    use Carbon\Carbon;
    use Exception;
    use GuzzleHttp\Client;
    use GuzzleHttp\Cookie\CookieJar;
    use Anibalealvarezs\FacebookGraphApi\Exceptions\FacebookRateLimitException;
    use GuzzleHttp\Exception\RequestException;
    use GuzzleHttp\Exception\GuzzleException;
    use Anibalealvarezs\ApiSkeleton\Classes\Exceptions\ApiRequestException;
    use Anibalealvarezs\ApiSkeleton\Classes\Exceptions\PermanentAuthenticationException;
    use InvalidArgumentException;
    use Psr\Log\LoggerInterface;

    class FacebookGraphApi extends BearerTokenClient
    {
        protected string $appId;
        protected string $appSecret;
        protected ?string $pageId;
        protected ?string $userAccessToken;
        protected ?string $longLivedUserAccessToken;
        protected ?string $appAccessToken;
        protected ?string $pageAccesstoken;
        protected ?string $longLivedPageAccesstoken;
        protected ?string $clientAccesstoken;
        protected ?string $longLivedClientAccesstoken;
        protected string $tokenPath = "";
        protected string $tokenIdentifier = "";
        protected string $apiVersion = "";
        protected int $sleep = 1000000;
        protected ?FacebookGraphAuth $auth;
        protected array $storedTokens = [];
        protected ?TokenSample $activeTokenSample = null;
        protected bool $inParentPerformRequest = false;

        /**
         * @param string $userId
         * @param string $appId
         * @param string $appSecret
         * @param string $redirectUrl
         * @param string|null $pageId
         * @param string|null $userAccessToken
         * @param string|null $longLivedUserAccessToken
         * @param string|null $appAccessToken
         * @param string|null $pageAccesstoken
         * @param string|null $longLivedPageAccesstoken
         * @param string|null $clientAccesstoken
         * @param string|null $longLivedClientAccesstoken
         * @param Client|null $guzzleClient
         * @param FacebookGraphAuth|null $auth
         * @param string $tokenPath
         * @param string $tokenIdentifier
         * @param string $apiVersion
         * @param int $sleep
         * @param LoggerInterface|null $logger
         * @throws Exception
         */
        public function __construct(
            string             $userId,
            string             $appId,
            string             $appSecret,
            string             $redirectUrl,
            ?string            $pageId = null,
            ?string            $userAccessToken = null,
            ?string            $longLivedUserAccessToken = null,
            ?string            $appAccessToken = null,
            ?string            $pageAccesstoken = null,
            ?string            $longLivedPageAccesstoken = null,
            ?string            $clientAccesstoken = null,
            ?string            $longLivedClientAccesstoken = null,
            ?Client            $guzzleClient = null,
            ?FacebookGraphAuth $auth = null,
            string             $tokenPath = "",
            string             $tokenIdentifier = "",
            string             $apiVersion = 'v25.0',
            int                $sleep = 200000,
            ?LoggerInterface   $logger = null,
            /** @var callable|null */
            $tokenRefresherCallback = null,
        )
        {
            $this->logger = $logger;
            parent::__construct(
                baseUrl: 'https://graph.facebook.com/',
                token: 'placeholder',
                authSettings: [
                    'location' => 'query',
                    'name'     => 'access_token',
                ],
                guzzleClient: $guzzleClient,
                logger: $logger,
                tokenRefresherCallback: $tokenRefresherCallback,
            );

            if (!$userId) {
                throw new InvalidArgumentException('User ID is required');
            }
            $this->setUserId($userId);
            $this->apiVersion = $apiVersion;
            $this->sleep = $sleep;
            $this->setAppId($appId);
            $this->pageId = $pageId;
            $this->setAppSecret($appSecret);
            $this->setRedirectUrl($redirectUrl);
            $this->setUserAccessToken($userAccessToken);
            $this->setLongLivedUserAccessToken($longLivedUserAccessToken);
            $this->setAppAccessToken($appAccessToken);
            $this->setPageAccesstoken($pageAccesstoken);
            $this->setLongLivedPageAccesstoken($longLivedPageAccesstoken);
            $this->setClientAccesstoken($clientAccesstoken);
            $this->setLongLivedClientAccesstoken($longLivedClientAccesstoken);
            $this->auth = $auth ?? new FacebookGraphAuth($guzzleClient);

            $this->tokenPath = $tokenPath;
            $this->tokenIdentifier = $tokenIdentifier ?: ($appId ? 'App_'.$appId : "");

            // Load tokens from storage if missing
            if ($this->tokenPath && file_exists($this->tokenPath)) {
                $this->storedTokens = json_decode(json: (string)file_get_contents($this->tokenPath), associative: true) ?: [];
                $serviceKey = $this->getServiceKey();
                if (isset($this->storedTokens[$userId][$serviceKey])) {
                    $tokens = $this->storedTokens[$userId][$serviceKey];
                    $this->longLivedUserAccessToken = $this->longLivedUserAccessToken ?: ($tokens['long_lived_user'] ?? null);
                    $this->appAccessToken = $this->appAccessToken ?: ($tokens['app'] ?? null);
                    $this->longLivedClientAccesstoken = $this->longLivedClientAccesstoken ?: ($tokens['long_lived_client'] ?? null);
                    if ($this->getPageId() && isset($tokens['long_lived_pages'][$this->getPageId()])) {
                        $this->longLivedPageAccesstoken = $this->longLivedPageAccesstoken ?: $tokens['long_lived_pages'][$this->getPageId()];
                    }
                }
            }

            $this->setResponseErrorDetector('error');
            $this->setRateLimitDetector([FacebookErrorClassifier::class, 'isRetryable']);
            $this->setErrorMessageParser(fn($data) => isset($data['error']) ?
                (($data['error']['message'] ?? 'Unknown Error')." (Type: ".($data['error']['type'] ?? 'N/A').", Code: ".($data['error']['code'] ?? 'N/A').")") :
                json_encode($data)
            );
        }

        public function getAppId(): string
        {
            return $this->appId;
        }

        public function setAppId(string $appId): void
        {
            $this->appId = $appId;
        }

        public function getPageId(): ?string
        {
            return $this->pageId;
        }

        public function setPageId(?string $pageId): void
        {
            $this->pageId = $pageId;
            $this->longLivedPageAccesstoken = null; // Clean to avoid leak

            if ($pageId && !empty($this->storedTokens)) {
                // Deep recursive search to bypass App_... and case-mismatches
                $this->longLivedPageAccesstoken = $this->findTokenDeeply($this->storedTokens, $pageId);
            }
        }

        protected function findTokenDeeply(array $data, string $pageId): ?string
        {
            // Check current level
            if (isset($data['long_lived_pages'][$pageId])) {
                return $data['long_lived_pages'][$pageId];
            }

            // Recurse deeper
            foreach ($data as $key => $value) {
                if (is_array($value)) {
                    $result = $this->findTokenDeeply($value, $pageId);
                    if ($result) {
                        return $result;
                    }
                }
            }

            return null;
        }

        public function getBaseUrl(): string
        {
            return parent::getBaseUrl().($this->apiVersion ? $this->apiVersion.'/' : '');
        }

        public function getAppSecret(): string
        {
            return $this->appSecret;
        }

        public function setAppSecret(string $appSecret): void
        {
            $this->appSecret = $appSecret;
        }

        public function getUserAccessToken(): ?string
        {
            return $this->userAccessToken;
        }

        public function setUserAccessToken(?string $userAccessToken): void
        {
            $this->userAccessToken = $userAccessToken;
        }

        public function getLongLivedUserAccessToken(): ?string
        {
            return $this->longLivedUserAccessToken;
        }

        public function setLongLivedUserAccessToken(?string $longLivedUserAccessToken): void
        {
            $this->longLivedUserAccessToken = $longLivedUserAccessToken;

            if ($this->tokenPath && $longLivedUserAccessToken) {
                $this->persistToken('long_lived_user', $longLivedUserAccessToken);
            }
        }

        public function getAppAccessToken(): ?string
        {
            return $this->appAccessToken;
        }

        public function setAppAccessToken(?string $appAccessToken): void
        {
            $this->appAccessToken = $appAccessToken;

            if ($this->tokenPath && $appAccessToken) {
                $this->persistToken('app', $appAccessToken);
            }
        }

        public function getPageAccesstoken(): ?string
        {
            return $this->pageAccesstoken;
        }

        public function setPageAccesstoken(?string $pageAccesstoken): void
        {
            $this->pageAccesstoken = $pageAccesstoken;
        }

        public function getLongLivedPageAccesstoken(): ?string
        {
            return $this->longLivedPageAccesstoken;
        }

        public function setLongLivedPageAccesstoken(?string $longLivedPageAccesstoken): void
        {
            $this->longLivedPageAccesstoken = $longLivedPageAccesstoken;

            if ($this->tokenPath && $longLivedPageAccesstoken) {
                $this->persistToken('long_lived_page', $longLivedPageAccesstoken);
            }
        }

        public function getClientAccesstoken(): ?string
        {
            return $this->clientAccesstoken;
        }

        public function setClientAccesstoken(?string $clientAccesstoken): void
        {
            $this->clientAccesstoken = $clientAccesstoken;
        }

        public function getLongLivedClientAccesstoken(): ?string
        {
            return $this->longLivedClientAccesstoken;
        }

        public function setLongLivedClientAccesstoken(?string $longLivedClientAccesstoken): void
        {
            $this->longLivedClientAccesstoken = $longLivedClientAccesstoken;

            if ($this->tokenPath && $longLivedClientAccesstoken) {
                $this->persistToken('long_lived_client', $longLivedClientAccesstoken);
            }
        }

        public function getTokenPath(): string
        {
            return $this->tokenPath;
        }

        public function setTokenPath(string $tokenPath): void
        {
            $this->tokenPath = $tokenPath;
        }

        public function getTokenIdentifier(): string
        {
            return $this->tokenIdentifier;
        }

        public function setTokenIdentifier(string $tokenIdentifier): void
        {
            $this->tokenIdentifier = $tokenIdentifier;
        }

        /**
         * @param string $type
         * @param string|null $token
         * @return void
         */
        protected function persistToken(string $type, ?string $token): void
        {
            if (!$this->tokenPath || !$token) {
                return;
            }

            $data = [];
            if (file_exists($this->tokenPath)) {
                $data = json_decode(json: (string)file_get_contents($this->tokenPath), associative: true) ?: [];
            }

            $userId = $this->getUserId();
            if (!isset($data[$userId]) || !is_array($data[$userId])) {
                $data[$userId] = [];
            }

            $serviceKey = $this->getServiceKey();

            // Deep ensure structure for serviceKey to avoid destroying data
            if (!isset($data[$userId])) {
                $data[$userId] = [];
            }

            // Check case-insensitive existence of serviceKey
            $existingKey = null;
            foreach (array_keys($data[$userId]) as $k) {
                if (strtolower((string)$k) === strtolower($serviceKey)) {
                    $existingKey = $k;
                    break;
                }
            }

            $keyToUse = $existingKey ?: $serviceKey;
            if (!isset($data[$userId][$keyToUse]) || !is_array($data[$userId][$keyToUse])) {
                $data[$userId][$keyToUse] = [];
            }

            if ($type === 'long_lived_page' && $this->getPageId()) {
                if (!isset($data[$userId][$keyToUse]['long_lived_pages']) || !is_array($data[$userId][$keyToUse]['long_lived_pages'])) {
                    $data[$userId][$keyToUse]['long_lived_pages'] = [];
                }
                $data[$userId][$keyToUse]['long_lived_pages'][$this->getPageId()] = $token;
            } else {
                $data[$userId][$keyToUse][$type] = $token;
            }

            // Final consistency check: if the main facebook_marketing node has the token, update it too
            if (isset($data['facebook_marketing']) && $type !== 'long_lived_page') {
                $data['facebook_marketing']['access_token'] = $token;
            }

            // Ensure directory exists
            $dir = dirname($this->tokenPath);
            if (!is_dir($dir)) {
                mkdir(directory: $dir, permissions: 0755, recursive: true);
            }

            file_put_contents(filename: $this->tokenPath, data: json_encode(value: $data, flags: JSON_PRETTY_PRINT));
            $this->storedTokens = $data;
        }

        /**
         * @return string
         */
        protected function getServiceKey(): string
        {
            return $this->tokenIdentifier ?: 'app_'.$this->getAppId();
        }

        /**
         * @param array $relativeUrls
         * @param TokenSample $tokenSample
         * @return array
         * @throws Exception
         */
        public function getBatch(array $relativeUrls, TokenSample $tokenSample = TokenSample::USER): array
        {
            $this->setSampleBasedToken($tokenSample);
            $token = $this->getTokenFromSample($tokenSample);

            $batch = array_map(function ($url) use ($token) {
                $separator = str_contains($url, '?') ? '&' : '?';

                return [
                    'method'       => 'GET',
                    'relative_url' => ltrim((string)$url, '/').$separator.'access_token='.$token,
                ];
            }, $relativeUrls);

            $query = [
                'batch' => json_encode($batch),
            ];

            $response = $this->performRequest(
                method: 'POST',
                endpoint: '',
                form_params: $query,
                tokenSample: $tokenSample,
            );

            return json_decode($response->getBody()->getContents(), true);
        }

        public function performRequest(
            string       $method,
            string       $endpoint,
            array        $query = [],
            array|string $body = "",
            array        $form_params = [],
            string       $baseUrl = "",
            array        $headers = [],
            array        $additionalHeaders = [],
            ?CookieJar   $cookies = null,
            bool         $verify = false,
            bool         $allowNewToken = true,
            string       $pathToSave = "",
            ?bool        $stream = null,
            mixed        $errorMessageNesting = null,
            int          $sleep = 0,
            array        $customErrors = [],
            bool         $ignoreAuth = false,
            mixed        $onFailure = null,
            int          $retries = 0,
            ?int         $maxRetries = null,
            ?TokenSample $tokenSample = null,
        ): mixed
        {
            if ($tokenSample !== null) {
                $resolvedTokenSample = $tokenSample;
            } elseif ($this->inParentPerformRequest && $this->activeTokenSample !== null) {
                $resolvedTokenSample = $this->activeTokenSample;
            } else {
                $resolvedTokenSample = TokenSample::USER;
            }

            $this->activeTokenSample = $resolvedTokenSample;

            $this->setSampleBasedToken($resolvedTokenSample);

            if ($this->logger) {
                $this->logger->debug("FB SDK Request: $method ".($baseUrl ?: $this->getBaseUrl()).$endpoint." - Query: ".json_encode($query));
            }

            $wasInParent = $this->inParentPerformRequest;
            $this->inParentPerformRequest = true;

            try {
                $result = parent::performRequest(
                    method: $method,
                    endpoint: $endpoint,
                    query: $query,
                    body: $body,
                    form_params: $form_params,
                    baseUrl: $baseUrl,
                    headers: $headers,
                    additionalHeaders: $additionalHeaders,
                    cookies: $cookies,
                    verify: $verify,
                    allowNewToken: $allowNewToken,
                    pathToSave: $pathToSave,
                    stream: $stream,
                    errorMessageNesting: $errorMessageNesting,
                    sleep: $sleep,
                    customErrors: $customErrors,
                    ignoreAuth: $ignoreAuth,
                    onFailure: $onFailure,
                    retries: $retries,
                    maxRetries: $maxRetries,
                );
            } finally {
                $this->inParentPerformRequest = $wasInParent;
            }

            if ($this->logger && $result instanceof \Psr\Http\Message\ResponseInterface) {
                $body = $result->getBody()->getContents();
                $result->getBody()->rewind();
                $this->logger->debug("FB SDK Response: ".substr($body, 0, 1000));
            }

            return $result;
        }

        /**
         * @param callable $callback
         * @param string $endpoint
         * @param array $query
         * @param TokenSample $tokenSample
         * @return void
         * @throws GuzzleException
         */
        protected function fetchAllAndProcess(
            callable    $callback,
            string      $endpoint,
            array       $query = [],
            TokenSample $tokenSample = TokenSample::USER,
            bool        $strictPagination = false
        ): void
        {
            $after = null;
            $prevAfter = null;
            $pageIndex = 1;
            do {
                if (!$this->updatePaginationQuery($query, $after, $prevAfter)) {
                    $this->logWarning("Pagination loop stopped: cursor unchanged ({$after}) for {$endpoint}");
                    if ($strictPagination) {
                        throw new \RuntimeException('Provider pagination did not advance; the result may be incomplete.');
                    }
                    break;
                }

                $this->logInfo("Fetching page {$pageIndex} for {$endpoint}" . ($after ? " (cursor: {$after})" : ""));

                $response = $this->performRequest(
                    method: 'GET',
                    endpoint: $endpoint,
                    query: $query,
                    sleep: $this->sleep,
                    tokenSample: $tokenSample,
                );

                $data = json_decode($response->getBody()->getContents(), true);
                if ($strictPagination && (!is_array($data) || !isset($data['data']) || !is_array($data['data']))) {
                    throw new \RuntimeException('Provider returned an incomplete asset page.');
                }
                $rowCount = count($data['data'] ?? []);
                $this->logInfo("Received page {$pageIndex} for {$endpoint} with {$rowCount} items.");

                if (!empty($data['data'])) {
                    $callback($data['data']);
                }

                $after = $data['paging']['cursors']['after'] ?? null;
                $pageIndex++;
            } while ($after && count($data['data'] ?? []) > 0);
        }

        /**
         * @param Exception $exception
         * @param mixed $onFailure
         * @return mixed
         * @throws Exception
         */
        protected function handleException(Exception $exception, mixed $onFailure = null): mixed
        {
            if ($exception instanceof ApiRequestException) {
                $message = $exception->getMessage();
                if (str_contains($message, '(#4)') || str_contains($message, 'Application request limit reached')) {
                    $usageHeaders = [];
                    $previous = $exception->getPrevious();
                    if ($previous instanceof RequestException && $previous->hasResponse()) {
                        $response = $previous->getResponse();
                        foreach (['X-App-Usage', 'X-Ad-Account-Usage', 'X-Business-Use-Case-Usage'] as $header) {
                            if ($response->hasHeader($header)) {
                                $usageHeaders[$header] = $response->getHeaderLine($header);
                            }
                        }
                    }
                    throw new FacebookRateLimitException($message, 4, $exception, array_filter($usageHeaders));
                }
            }

            if (FacebookErrorClassifier::isPermanentAuthError($exception)) {
                throw new PermanentAuthenticationException("Permanent authentication failure: " . $exception->getMessage(), $exception->getCode(), $exception);
            }

            return parent::handleException($exception, $onFailure);
        }

        public function getNewToken(): ?string
        {
            $newToken = parent::getNewToken();

            if ($newToken) {
                // Determine which token was just refreshed based on the active sample
                // and update the local properties so that setSampleBasedToken() doesn't
                // overwrite it with the old expired token during the recursive retry.
                if ($this->activeTokenSample === TokenSample::PAGE) {
                    $this->setLongLivedPageAccesstoken($newToken);
                    $this->setPageAccesstoken($newToken);
                } elseif ($this->activeTokenSample === TokenSample::APP) {
                    $this->setAppAccessToken($newToken);
                } elseif ($this->activeTokenSample === TokenSample::CLIENT) {
                    $this->setLongLivedClientAccesstoken($newToken);
                    $this->setClientAccesstoken($newToken);
                } else {
                    $this->setLongLivedUserAccessToken($newToken);
                    $this->setUserAccessToken($newToken);
                }
            }

            return $newToken;
        }

        /**
         * @throws GuzzleException
         * @throws Exception
         */
        public function setSampleBasedToken(TokenSample $tokenSample): void
        {
            $guzzleClient = $this->guzzleClient;

            if ($tokenSample === TokenSample::USER) {
                if (!$this->getLongLivedUserAccessToken() || ($this->getLongLivedUserAccessToken() === 'placeholder')) {
                    $userToken = trim($this->getUserAccessToken() ?: '');
                    try {
                        $tokenResponse = (new FacebookGraphAuth($guzzleClient))->getLongLivedUserAccessToken(
                            $this->getAppId(),
                            $this->getAppSecret(),
                            $userToken,
                        );
                        $this->setLongLivedUserAccessToken($tokenResponse['access_token']);
                    } catch (Exception $e) {
                        $this->setLongLivedUserAccessToken($userToken);
                    }
                }
            } elseif ($tokenSample === TokenSample::APP) {
                if (!$this->getAppAccessToken() || ($this->getAppAccessToken() === 'placeholder')) {
                    $tokenResponse = (new FacebookGraphAuth($guzzleClient))->getAppAccessToken(
                        $this->getAppId(),
                        $this->getAppSecret(),
                    );
                    $this->setAppAccessToken($tokenResponse['access_token']);
                }
            } elseif ($tokenSample === TokenSample::PAGE) {
                if (!$this->getLongLivedPageAccesstoken() || ($this->getLongLivedPageAccesstoken() === 'placeholder')) {
                    if (!$this->getLongLivedUserAccessToken() || ($this->getLongLivedUserAccessToken() === 'placeholder')) {
                        $userToken = trim($this->getUserAccessToken() ?: '');
                        try {
                            $tokenResponse = (new FacebookGraphAuth($guzzleClient))->getLongLivedUserAccessToken(
                                $this->getAppId(),
                                $this->getAppSecret(),
                                $userToken,
                            );
                            $this->setLongLivedUserAccessToken($tokenResponse['access_token']);
                        } catch (Exception $e) {
                            $this->setLongLivedUserAccessToken($userToken);
                        }
                    }
                    $userToken = $this->getLongLivedUserAccessToken() ?: $this->getUserAccessToken();
                    if (!$userToken || $userToken === 'placeholder') {
                        throw new Exception("Missing or invalid user access token for page token resolution.");
                    }

                    $targetPageId = trim((string)$this->getPageId());
                    $allPages = [];
                    $after = null;
                    $auth = $this->auth ?: new FacebookGraphAuth($guzzleClient);
                    $userId = ($this->getUserId() && $this->getUserId() !== 'system') ? $this->getUserId() : 'me';

                    $prevAfter = null;
                    $query = [
                        'access_token' => $userToken,
                        'limit'        => 100
                    ];
                    do {
                        if (!$this->updatePaginationQuery($query, $after, $prevAfter)) {
                            break;
                        }

                        $endpoint = $userId.'/accounts';

                        $retries = 3;
                        $response = null;
                        while ($retries > 0) {
                            try {
                                $response = $auth->performRequest(
                                    method: 'GET',
                                    endpoint: $endpoint,
                                    query: $query
                                );
                                break;
                            } catch (Exception $e) {
                                $retries--;
                                if ($retries === 0) {
                                    if (empty($allPages)) {
                                        throw new Exception("Failed to resolve page tokens for user '{$userId}' after multiple attempts: ".$e->getMessage(), 0, $e);
                                    }
                                    break;
                                }
                                usleep(500000); // Wait 0.5s before retry
                            }
                        }
                        if (!$response) break;
                        $tokenResponse = json_decode($response->getBody()->getContents(), true);

                        $allPages = array_merge($allPages, $tokenResponse['data'] ?? []);
                        $after = $tokenResponse['paging']['cursors']['after'] ?? null;

                        // Check if target page is in current batch
                        $pageMatch = array_filter(
                            $tokenResponse['data'] ?? [],
                            fn($p) => trim((string)($p['id'] ?? '')) === $targetPageId
                        );

                        if (!empty($pageMatch)) {
                            $pageMatch = array_values($pageMatch);
                            $this->setLongLivedPageAccesstoken($pageMatch[0]['access_token']);

                            return; // Found it!
                        }
                    } while ($after && !empty($tokenResponse['data']));

                    $available = array_values(array_filter(array_map(
                        static function ($page) {
                            $pageId = trim((string)($page['id'] ?? ''));
                            $pageName = trim((string)($page['name'] ?? 'Unknown page'));

                            if ($pageId === '' && $pageName === '') {
                                return null;
                            }

                            return sprintf('%s (%s)', $pageName !== '' ? $pageName : 'Unknown page', $pageId !== '' ? $pageId : 'unknown');
                        },
                        $allPages
                    )));
                    throw new Exception("Page ID '{$targetPageId}' not found in Meta account. Available pages: ".implode(', ', $available ?: ['[no page data returned]']));
                }
            } elseif ($tokenSample === TokenSample::CLIENT) {
                if (!$this->getLongLivedClientAccesstoken() || ($this->getLongLivedClientAccesstoken() === 'placeholder')) {
                    $tokenResponse = (new FacebookGraphAuth($guzzleClient))->getLongLivedClientAccesstoken(
                        $this->getAppId(),
                        $this->getAppSecret(),
                        $this->getRedirectUrl(),
                        $this->getLongLivedUserAccessToken()
                    );
                    $this->setLongLivedClientAccesstoken($tokenResponse['access_token']);
                }
            }

            $token = $this->getTokenFromSample($tokenSample);

            if ($token) {
                $this->setToken($token);
            }
        }

        /**
         * Get the token string for a given sample.
         *
         * @param TokenSample $tokenSample
         * @return string
         */
        public function getTokenFromSample(TokenSample $tokenSample): string
        {
            return match ($tokenSample) {
                TokenSample::USER => (string)($this->getLongLivedUserAccessToken() ?: $this->getUserAccessToken()),
                TokenSample::APP => (string)$this->getAppAccessToken(),
                TokenSample::PAGE => (string)($this->getLongLivedPageAccesstoken() ?: $this->getPageAccesstoken() ?: $this->getLongLivedUserAccessToken() ?: $this->getUserAccessToken()),
                TokenSample::CLIENT => (string)($this->getLongLivedClientAccesstoken() ?: $this->getClientAccesstoken() ?: $this->getLongLivedUserAccessToken() ?: $this->getUserAccessToken()),
            };
        }

        /**
         * Get current user details.
         *
         * @see https://developers.facebook.com/docs/graph-api/reference/user/
         *
         * @param UserPermission[] $permissions
         * @param bool $includeMetadata
         * @return array
         * @throws GuzzleException
         */
        public function getMe(
            array $permissions = [],
            bool  $includeMetadata = true
        ): array
        {
            // Merge fields from provided permissions
            $fields = [];
            foreach ($permissions as $permission) {
                if ($permission instanceof UserPermission) {
                    $fields[] = $permission->fields();
                }
            }

            // Use default fields if no permissions are provided
            $fieldsString = !empty($fields) ? implode(',', array_unique(explode(',', implode(',', $fields)))) : 'id,name';

            $query = [
                'fields' => $fieldsString,
            ];

            $response = $this->performRequest(
                method: 'GET',
                endpoint: 'me',
                query: $query,
            );

            return json_decode($response->getBody()->getContents(), true);
        }

        /**
         * Get Facebook Pages where the current user has a role.
         *
         * @see https://developers.facebook.com/docs/graph-api/reference/user/accounts/
         * @note Requires 'pages_show_list' or 'pages_read_engagement' permission.
         *
         * @param PagePermission[] $permissions
         * @param int $limit
         * @return array
         * @throws GuzzleException
         */
        public function getMyPages(
            array   $permissions = [],
            int     $limit = 100,
            ?string $fields = null,
        ): array
        {
            $pages = [];
            $this->getMyPagesAndProcess(
                callback: function ($data) use (&$pages) {
                    $pages = array_merge($pages, $data);
                },
                permissions: $permissions,
                limit: $limit,
                fields: $fields,
            );

            return ['data' => $pages];
        }

        /**
         * @param callable $callback
         * @param PagePermission[] $permissions
         * @param int $limit
         * @param string|null $fields
         * @return void
         * @throws GuzzleException
         */
        public function getMyPagesAndProcess(
            callable $callback,
            array    $permissions = [],
            int      $limit = 100,
            ?string  $fields = null,
        ): void
        {
            $fieldsString = $fields;
            if (!$fieldsString) {
                $permissionFields = [];
                foreach ($permissions as $permission) {
                    if ($permission instanceof PagePermission) {
                        $permissionFields[] = $permission->fields();
                    }
                }
                $fieldsString = !empty($permissionFields) ? implode(',', array_unique(explode(',', implode(',', array_filter($permissionFields))))) : 'id,name,access_token';
            }

            $this->fetchAllAndProcess(
                callback: $callback,
                endpoint: 'me/accounts',
                query: ['limit' => min($limit, 100), 'fields' => $fieldsString],
            );
        }

        /**
         * Get Facebook Pages for a specific user.
         *
         * @param string $userId
         * @param array $permissions
         * @param int $limit
         * @param string|null $fields
         * @return array
         * @throws GuzzleException
         */
        public function getPages(
            string  $userId,
            array   $permissions = [],
            int     $limit = 100,
            ?string $fields = null,
            bool    $strictPagination = false,
        ): array
        {
            $pages = [];
            $this->getPagesAndProcess(
                callback: function ($data) use (&$pages) {
                    $pages = array_merge($pages, $data);
                },
                userId: $userId,
                permissions: $permissions,
                limit: $limit,
                fields: $fields,
                strictPagination: $strictPagination,
            );

            return ['data' => $pages];
        }

        /**
         * @param callable $callback
         * @param string $userId
         * @param array $permissions
         * @param int $limit
         * @param string|null $fields
         * @return void
         * @throws GuzzleException
         */
        public function getPagesAndProcess(
            callable $callback,
            string   $userId,
            array    $permissions = [],
            int      $limit = 100,
            ?string  $fields = null,
            bool     $strictPagination = false,
        ): void
        {
            $fieldsString = $fields;
            if (!$fieldsString) {
                $permissionFields = [];
                foreach ($permissions as $permission) {
                    if ($permission instanceof PagePermission) {
                        $permissionFields[] = $permission->fields();
                    }
                }
                $fieldsString = !empty($permissionFields) ? implode(',', array_unique(explode(',', implode(',', array_filter($permissionFields))))) : 'id,name,access_token';
            }

            $this->fetchAllAndProcess(
                callback: $callback,
                endpoint: "{$userId}/accounts",
                query: ['limit' => min($limit, 100), 'fields' => $fieldsString],
                strictPagination: $strictPagination,
            );
        }

        /**
         * @param PagePermission[] $permissions
         * @param array $pagesIds
         * @return array
         * @throws GuzzleException
         */
        public function getMyPagesByBatch(array $pagesIds, array $permissions = []): array
        {
            // Merge fields from provided permissions
            $fields = [];
            foreach ($permissions as $permission) {
                if ($permission instanceof PagePermission) {
                    $fields[] = $permission->fields();
                }
            }

            // Use default fields if no permissions are provided
            $fieldsString = !empty($fields) ? implode(',', array_unique(explode(',', implode(',', array_filter($fields))))) : 'id,name,access_token';

            $query = [
                'batch' => json_encode(array_map(function ($pageId) use ($fieldsString) {
                    return [
                        'method'       => 'GET',
                        'relative_url' => "{$pageId}?fields={$fieldsString}",
                    ];
                }, $pagesIds)),
            ];

            $response = $this->performRequest(
                method: 'POST',
                endpoint: '',
                form_params: $query,
            );

            $results = json_decode($response->getBody()->getContents(), true);
            if (!$results) {
                return [];
            }

            return array_map(function ($item) {
                return json_decode($item['body'] ?? "{}", true);
            }, $results);
        }

        /**
         * Get Ad Accounts available to the current user.
         *
         * @see https://developers.facebook.com/docs/marketing-api/reference/user/adaccounts/
         * @note Ad Account IDs are usually prefixed with 'act_'.
         *
         * @param int $limit
         * @return array
         * @throws GuzzleException
         */
        public function getMyAdAccounts(
            int     $limit = 100,
            ?string $fields = null,
        ): array
        {
            $accounts = [];
            $this->getMyAdAccountsAndProcess(
                callback: function ($data) use (&$accounts) {
                    $accounts = array_merge($accounts, $data);
                },
                limit: $limit,
                fields: $fields,
            );

            return ['data' => $accounts];
        }

        /**
         * @param callable $callback
         * @param int $limit
         * @param string|null $fields
         * @return void
         * @throws GuzzleException
         */
        public function getMyAdAccountsAndProcess(
            callable $callback,
            int      $limit = 100,
            ?string  $fields = null,
        ): void
        {
            $this->fetchAllAndProcess(
                callback: $callback,
                endpoint: 'me/adaccounts',
                query: ['limit' => min($limit, 100), 'fields' => $fields ?: AdAccountPermission::DEFAULT->fields()],
            );
        }

        /**
         * Get Ad Accounts for a specific user.
         *
         * @param string $userId
         * @param int $limit
         * @param string|null $fields
         * @return array
         * @throws GuzzleException
         */
        public function getAdAccounts(
            string  $userId,
            int     $limit = 100,
            ?string $fields = null,
            bool    $strictPagination = false,
        ): array
        {
            $accounts = [];
            $this->getAdAccountsAndProcess(
                callback: function ($data) use (&$accounts) {
                    $accounts = array_merge($accounts, $data);
                },
                userId: $userId,
                limit: $limit,
                fields: $fields,
                strictPagination: $strictPagination,
            );

            return ['data' => $accounts];
        }

        /**
         * @param callable $callback
         * @param string $userId
         * @param int $limit
         * @param string|null $fields
         * @return void
         * @throws GuzzleException
         */
        public function getAdAccountsAndProcess(
            callable $callback,
            string   $userId,
            int      $limit = 100,
            ?string  $fields = null,
            bool     $strictPagination = false,
        ): void
        {
            $this->fetchAllAndProcess(
                callback: $callback,
                endpoint: "{$userId}/adaccounts",
                query: ['limit' => min($limit, 100), 'fields' => $fields ?: AdAccountPermission::DEFAULT->fields()],
                strictPagination: $strictPagination,
            );
        }

        /**
         * Get Ads Pixels for a specific ad account.
         *
         * @see https://developers.facebook.com/docs/marketing-api/reference/ad-account/adspixels/
         *
         * @param string $adAccountId
         * @param int $limit
         * @return array
         * @throws GuzzleException
         */
        public function getAdAccountPixels(
            string $adAccountId,
            int    $limit = 100,
        ): array
        {
            $adAccountId = $this->formatAdAccountId($adAccountId);

            $response = $this->performRequest(
                method: 'GET',
                endpoint: ''.$adAccountId.'/adspixels',
                query: [
                    'limit'  => min($limit, 100),
                    'fields' => 'id,name,data_use_setting,creation_time,last_fired_time',
                ],
            );

            return json_decode($response->getBody()->getContents(), true);
        }

        /**
         * Get statistics for a specific Ads Pixel.
         *
         * @see https://developers.facebook.com/docs/marketing-api/reference/ads-pixel/stats/
         *
         * @param string $pixelId
         * @param string|null $since
         * @param string|null $until
         * @return array
         * @throws GuzzleException
         */
        public function getAdPixelStats(
            string  $pixelId,
            ?string $since = null,
            ?string $until = null,
        ): array
        {
            $query = [];
            if ($since) {
                $query['since'] = $since;
            }
            if ($until) {
                $query['until'] = $until;
            }

            $response = $this->performRequest(
                method: 'GET',
                endpoint: ''.$pixelId.'/stats',
                query: $query,
            );

            return json_decode($response->getBody()->getContents(), true);
        }

        /**
         * Send events to a Facebook Pixel (Conversions API).
         *
         * @see https://developers.facebook.com/docs/marketing-api/conversions-api/
         *
         * @param string $pixelId
         * @param array $events Array of event arrays. Each event should contain 'event_name', 'event_time', 'user_data', etc.
         * @param string|null $testEventCode Optional test event code to verify events in Events Manager.
         * @return array
         * @throws GuzzleException
         */
        public function sendPixelEvents(
            string  $pixelId,
            array   $events,
            ?string $testEventCode = null,
        ): array
        {
            $data = [
                'data' => $events,
            ];
            if ($testEventCode) {
                $data['test_event_code'] = $testEventCode;
            }

            $response = $this->performRequest(
                method: 'POST',
                endpoint: ''.$pixelId.'/events',
                body: json_encode($data),
                headers: [
                    'Content-Type' => 'application/json',
                ],
            );

            return json_decode($response->getBody()->getContents(), true);
        }

        /**
         * Get Custom Audiences for a specific ad account.
         *
         * @see https://developers.facebook.com/docs/marketing-api/reference/ad-account/customaudiences/
         *
         * @param string $adAccountId
         * @param int $limit
         * @return array
         * @throws GuzzleException
         */
        public function getAdAccountCustomAudiences(
            string $adAccountId,
            int    $limit = 100,
        ): array
        {
            $adAccountId = $this->formatAdAccountId($adAccountId);

            $response = $this->performRequest(
                method: 'GET',
                endpoint: ''.$adAccountId.'/customaudiences',
                query: [
                    'limit'  => min($limit, 100),
                    'fields' => 'id,name,description,approximate_count_lower_bound,approximate_count_upper_bound,delivery_status,subtype',
                ],
            );

            return json_decode($response->getBody()->getContents(), true);
        }

        /**
         * Get delivery status for a specific Custom Audience.
         *
         * @param string $audienceId
         * @return array
         * @throws GuzzleException
         */
        public function getCustomAudienceDeliveryStatus(
            string $audienceId,
        ): array
        {
            $response = $this->performRequest(
                method: 'GET',
                endpoint: ''.$audienceId,
                query: [
                    'fields' => 'delivery_status',
                ],
            );

            return json_decode($response->getBody()->getContents(), true);
        }

        /**
         * Create a Custom Audience for an Ad Account.
         *
         * @see https://developers.facebook.com/docs/marketing-api/reference/ad-account/customaudiences/#Creating
         *
         * @param string $adAccountId
         * @param string $name
         * @param string $subtype E.g., 'CUSTOM', 'WEBSITE', 'APP', 'OFFLINE', 'CRM'.
         * @param string|null $description
         * @return array
         * @throws GuzzleException
         */
        public function createCustomAudience(
            string  $adAccountId,
            string  $name,
            string  $subtype = 'CUSTOM',
            ?string $description = null,
        ): array
        {
            $adAccountId = $this->formatAdAccountId($adAccountId);

            $params = [
                'name'                 => $name,
                'subtype'              => $subtype,
                'customer_file_source' => 'USER_PROVIDED_ONLY',
            ];
            if ($description) {
                $params['description'] = $description;
            }

            $response = $this->performRequest(
                method: 'POST',
                endpoint: ''.$adAccountId.'/customaudiences',
                form_params: $params,
            );

            return json_decode($response->getBody()->getContents(), true);
        }

        /**
         * Add users to a Custom Audience.
         *
         * @see https://developers.facebook.com/docs/marketing-api/reference/custom-audience/users/
         *
         * @param string $audienceId
         * @param array $schema List of fields being uploaded (e.g., ['EMAIL', 'PHONE']).
         * @param array $data List of user data arrays, hashed if required by Facebook.
         * @return array
         * @throws GuzzleException
         */
        public function addUsersToCustomAudience(
            string $audienceId,
            array  $schema,
            array  $data,
        ): array
        {
            $payload = [
                'payload' => [
                    'schema' => $schema,
                    'data'   => $data,
                ],
            ];

            $response = $this->performRequest(
                method: 'POST',
                endpoint: ''.$audienceId.'/users',
                body: json_encode($payload),
                headers: [
                    'Content-Type' => 'application/json',
                ],
            );

            return json_decode($response->getBody()->getContents(), true);
        }

        /**
         * Get posts published by a Facebook Page.
         *
         * @see https://developers.facebook.com/docs/graph-api/reference/page/feed/
         * @note This method uses the '/posts' endpoint which only includes posts from the Page itself.
         *
         * @param string $pageId
         * @param string|FacebookPostField[]|string[]|null $postFields
         * @param bool $includeAttachments
         * @param bool $includeComments
         * @param bool $includeReactions
         * @param bool $includeDynamicPosts
         * @param bool $includeSharedPosts
         * @param bool $includeSponsorTags
         * @param bool $includeTo
         * @param int $limit
         * @return array
         * @throws GuzzleException
         */
        public function getFacebookPosts(
            string            $pageId,
            string|array|null $postFields = null, // Comma-separated list of fields
            bool              $includeAttachments = false,
            bool              $includeComments = false,
            bool              $includeReactions = false,
            bool              $includeDynamicPosts = false,
            bool              $includeSharedPosts = false,
            bool              $includeSponsorTags = false,
            bool              $includeTo = false,
            int               $limit = 10, // Max is 100, but it's limited to 10 by default due to Facebook API limitations
            array             $additionalParams = [],
        ): array
        {
            $posts = [];
            $this->getFacebookPostsAndProcess(
                callback: function ($data) use (&$posts) {
                    $posts = array_merge($posts, $data);
                },
                pageId: $pageId,
                postFields: $postFields,
                includeAttachments: $includeAttachments,
                includeComments: $includeComments,
                includeReactions: $includeReactions,
                includeDynamicPosts: $includeDynamicPosts,
                includeSharedPosts: $includeSharedPosts,
                includeSponsorTags: $includeSponsorTags,
                includeTo: $includeTo,
                limit: $limit,
                additionalParams: $additionalParams,
            );

            return ['data' => $posts];
        }

        /**
         * @param callable $callback
         * @param string $pageId
         * @param string|array|null $postFields
         * @param bool $includeAttachments
         * @param bool $includeComments
         * @param bool $includeReactions
         * @param bool $includeDynamicPosts
         * @param bool $includeSharedPosts
         * @param bool $includeSponsorTags
         * @param bool $includeTo
         * @param int $limit
         * @param array $additionalParams
         * @return void
         * @throws GuzzleException
         */
        public function getFacebookPostsAndProcess(
            callable          $callback,
            string            $pageId,
            string|array|null $postFields = null,
            bool              $includeAttachments = false,
            bool              $includeComments = false,
            bool              $includeReactions = false,
            bool              $includeDynamicPosts = false,
            bool              $includeSharedPosts = false,
            bool              $includeSponsorTags = false,
            bool              $includeTo = false,
            int               $limit = 10,
            array             $additionalParams = [],
        ): void
        {
            $fieldsString = null;
            if ($postFields) {
                $fieldsString = is_array($postFields) ?
                    implode(',', array_map(fn($field) => (
                    $field instanceof FacebookPostField ?
                        $field->value :
                        $field
                    ), $postFields)) :
                    $postFields;
            } else {
                $fieldsString = FacebookPostField::toSafeFieldList($includeDynamicPosts, $includeSharedPosts, $includeSponsorTags, $includeTo);
                if ($includeAttachments) {
                    $fieldsString .= ',attachments';
                }
                if ($includeComments) {
                    $fieldsString .= ',comments';
                }
                if ($includeReactions) {
                    $fieldsString .= ',reactions';
                }
            }

            $query = [
                'fields' => $fieldsString,
                'limit'  => min($limit, 100),
            ];

            if (!empty($additionalParams)) {
                $query = array_merge($query, $additionalParams);
            }

            $this->fetchAllAndProcess(
                callback: $callback,
                endpoint: $pageId.'/posts',
                query: $query,
                tokenSample: TokenSample::PAGE,
            );
        }

        /**
         * Get ad campaigns for a specific ad account.
         *
         * @see https://developers.facebook.com/docs/marketing-api/reference/ad-account/campaigns/
         *
         * @param string $adAccountId
         * @param string|CampaignField[]|string[]|null $campaignFields
         * @param int $limit
         * @return array
         * @throws GuzzleException
         */
        public function getCampaigns(
            string            $adAccountId,
            string|array|null $campaignFields = null, // Comma-separated list of fields
            int               $limit = 100,
            array             $additionalParams = [],
        ): array
        {
            $campaigns = [];
            $this->getCampaignsAndProcess(
                callback: function ($data) use (&$campaigns) {
                    $campaigns = array_merge($campaigns, $data);
                },
                adAccountId: $adAccountId,
                campaignFields: $campaignFields,
                limit: $limit,
                additionalParams: $additionalParams,
            );

            return ['data' => $campaigns];
        }

        /**
         * @param callable $callback
         * @param string $adAccountId
         * @param string|array|null $campaignFields
         * @param int $limit
         * @param array $additionalParams
         * @return void
         * @throws GuzzleException
         */
        public function getCampaignsAndProcess(
            callable          $callback,
            string            $adAccountId,
            string|array|null $campaignFields = null,
            int               $limit = 100,
            array             $additionalParams = [],
        ): void
        {
            $query = [
                'fields' => $campaignFields ?
                    (
                    is_array($campaignFields) ?
                        implode(',', array_map(fn($field) => ($field instanceof CampaignField ? $field->value : $field), $campaignFields)) :
                        $campaignFields
                    ) :
                    CampaignField::toCommaSeparatedList(),
                'limit'  => min($limit, 100),
            ];

            if (!empty($additionalParams)) {
                $query = array_merge($query, $additionalParams);
            }

            $this->fetchAllAndProcess(
                callback: $callback,
                endpoint: $this->formatAdAccountId($adAccountId).'/campaigns',
                query: $query,
            );
        }

        /**
         * @param string $adAccountId
         * @param string|CampaignField[]|string[]|null $campaignFields
         * @param int $limit
         * @param array $additionalParams
         * @return array
         * @throws GuzzleException
         */
        public function getCampaignsAll(
            string            $adAccountId,
            string|array|null $campaignFields = null,
            int               $limit = 100,
            array             $additionalParams = [],
        ): array
        {
            $campaigns = [];
            $this->getCampaignsAllAndProcess(
                callback: function ($data) use (&$campaigns) {
                    $campaigns = array_merge($campaigns, $data);
                },
                adAccountId: $adAccountId,
                campaignFields: $campaignFields,
                limit: $limit,
                additionalParams: $additionalParams,
            );

            return ['data' => $campaigns];
        }

        /**
         * @param callable $callback
         * @param string $adAccountId
         * @param string|CampaignField[]|string[]|null $campaignFields
         * @param int $limit
         * @param array $additionalParams
         * @return void
         * @throws GuzzleException
         */
        public function getCampaignsAllAndProcess(
            callable          $callback,
            string            $adAccountId,
            string|array|null $campaignFields = null,
            int               $limit = 100,
            array             $additionalParams = [],
        ): void
        {
            $query = [
                'fields' => $campaignFields ? (is_array($campaignFields) ? implode(',', array_map(fn($field) => ($field instanceof CampaignField ? $field->value : $field), $campaignFields)) : $campaignFields) : CampaignField::toCommaSeparatedList(),
                'limit'  => min($limit, 100),
            ];

            if (!empty($additionalParams)) {
                $query = array_merge($query, $additionalParams);
            }

            $this->fetchAllAndProcess(
                callback: $callback,
                endpoint: $this->formatAdAccountId($adAccountId).'/campaigns',
                query: $query,
            );
        }

        /**
         * Get individual ads for a specific ad account.
         *
         * @see https://developers.facebook.com/docs/marketing-api/reference/ad-account/ads/
         *
         * @param string $adAccountId
         * @param string|AdField[]|string[]|null $adFields
         * @param int $limit
         * @return array
         * @throws GuzzleException
         */
        public function getAds(
            string            $adAccountId,
            string|array|null $adFields = null, // Comma-separated list of fields
            int               $limit = 100,
            array             $additionalParams = [],
        ): array
        {
            $ads = [];
            $this->getAdsAndProcess(
                callback: function ($data) use (&$ads) {
                    $ads = array_merge($ads, $data);
                },
                adAccountId: $adAccountId,
                adFields: $adFields,
                limit: $limit,
                additionalParams: $additionalParams,
            );

            return ['data' => $ads];
        }

        /**
         * @param callable $callback
         * @param string $adAccountId
         * @param string|array|null $adFields
         * @param int $limit
         * @param array $additionalParams
         * @return void
         * @throws GuzzleException
         */
        public function getAdsAndProcess(
            callable          $callback,
            string            $adAccountId,
            string|array|null $adFields = null,
            int               $limit = 100,
            array             $additionalParams = [],
        ): void
        {
            $query = [
                'fields' => $adFields ?
                    (
                    is_array($adFields) ?
                        implode(',', array_map(fn($field) => ($field instanceof AdField ? $field->value : $field), $adFields)) :
                        $adFields
                    ) :
                    AdField::toCommaSeparatedList(),
                'limit'  => min($limit, 100),
            ];

            if (!empty($additionalParams)) {
                $query = array_merge($query, $additionalParams);
            }

            $this->fetchAllAndProcess(
                callback: $callback,
                endpoint: $this->formatAdAccountId($adAccountId).'/ads',
                query: $query,
            );
        }

        /**
         * @param string $adAccountId
         * @param string|AdField[]|string[]|null $adFields
         * @param int $limit
         * @param array $additionalParams
         * @return array
         * @throws GuzzleException
         */
        public function getAdsAll(
            string            $adAccountId,
            string|array|null $adFields = null,
            int               $limit = 100,
            array             $additionalParams = [],
        ): array
        {
            $ads = [];
            $this->getAdsAllAndProcess(
                callback: function ($data) use (&$ads) {
                    $ads = array_merge($ads, $data);
                },
                adAccountId: $adAccountId,
                adFields: $adFields,
                limit: $limit,
                additionalParams: $additionalParams,
            );

            return ['data' => $ads];
        }

        /**
         * @param callable $callback
         * @param string $adAccountId
         * @param string|AdField[]|string[]|null $adFields
         * @param int $limit
         * @param array $additionalParams
         * @return void
         * @throws GuzzleException
         */
        public function getAdsAllAndProcess(
            callable          $callback,
            string            $adAccountId,
            string|array|null $adFields = null,
            int               $limit = 100,
            array             $additionalParams = [],
        ): void
        {
            $query = [
                'fields' => $adFields ? (is_array($adFields) ? implode(',', array_map(fn($field) => ($field instanceof AdField ? $field->value : $field), $adFields)) : $adFields) : AdField::toCommaSeparatedList(),
                'limit'  => min($limit, 100),
            ];

            if (!empty($additionalParams)) {
                $query = array_merge($query, $additionalParams);
            }

            $this->fetchAllAndProcess(
                callback: $callback,
                endpoint: $this->formatAdAccountId($adAccountId).'/ads',
                query: $query,
            );
        }

        /**
         * Get ad sets for a specific ad account.
         *
         * @see https://developers.facebook.com/docs/marketing-api/reference/ad-account/adsets/
         *
         * @param string $adAccountId
         * @param string|AdsetField[]|string[]|null $adsetFields
         * @param int $limit
         * @return array
         * @throws GuzzleException
         */
        public function getAdsets(
            string            $adAccountId,
            string|array|null $adsetFields = null, // Comma-separated list of fields
            int               $limit = 100,
            array             $additionalParams = [],
        ): array
        {
            $adsets = [];
            $this->getAdsetsAndProcess(
                callback: function ($data) use (&$adsets) {
                    $adsets = array_merge($adsets, $data);
                },
                adAccountId: $adAccountId,
                adsetFields: $adsetFields,
                limit: $limit,
                additionalParams: $additionalParams,
            );

            return ['data' => $adsets];
        }

        /**
         * @param callable $callback
         * @param string $adAccountId
         * @param string|array|null $adsetFields
         * @param int $limit
         * @param array $additionalParams
         * @return void
         * @throws GuzzleException
         */
        public function getAdsetsAndProcess(
            callable          $callback,
            string            $adAccountId,
            string|array|null $adsetFields = null,
            int               $limit = 100,
            array             $additionalParams = [],
        ): void
        {
            $query = [
                'fields' => $adsetFields ?
                    (
                    is_array($adsetFields) ?
                        implode(',', array_map(fn($field) => ($field instanceof AdsetField ? $field->value : $field), $adsetFields)) :
                        $adsetFields
                    ) :
                    AdsetField::toCommaSeparatedList(),
                'limit'  => min($limit, 100),
            ];

            if (!empty($additionalParams)) {
                $query = array_merge($query, $additionalParams);
            }

            $this->fetchAllAndProcess(
                callback: $callback,
                endpoint: $this->formatAdAccountId($adAccountId).'/adsets',
                query: $query,
            );
        }

        /**
         * @param string $adAccountId
         * @param string|AdsetField[]|string[]|null $adsetFields
         * @param int $limit
         * @param array $additionalParams
         * @return array
         * @throws GuzzleException
         */
        public function getAdsetsAll(
            string            $adAccountId,
            string|array|null $adsetFields = null,
            int               $limit = 100,
            array             $additionalParams = [],
        ): array
        {
            $adsets = [];
            $this->getAdsetsAllAndProcess(
                callback: function ($data) use (&$adsets) {
                    $adsets = array_merge($adsets, $data);
                },
                adAccountId: $adAccountId,
                adsetFields: $adsetFields,
                limit: $limit,
                additionalParams: $additionalParams,
            );

            return ['data' => $adsets];
        }

        /**
         * @param callable $callback
         * @param string $adAccountId
         * @param string|AdsetField[]|string[]|null $adsetFields
         * @param int $limit
         * @param array $additionalParams
         * @return void
         * @throws GuzzleException
         */
        public function getAdsetsAllAndProcess(
            callable          $callback,
            string            $adAccountId,
            string|array|null $adsetFields = null,
            int               $limit = 100,
            array             $additionalParams = [],
        ): void
        {
            $query = [
                'fields' => $adsetFields ? (is_array($adsetFields) ? implode(',', array_map(fn($field) => ($field instanceof AdsetField ? $field->value : $field), $adsetFields)) : $adsetFields) : AdsetField::toCommaSeparatedList(),
                'limit'  => min($limit, 100),
            ];

            if (!empty($additionalParams)) {
                $query = array_merge($query, $additionalParams);
            }

            $this->fetchAllAndProcess(
                callback: $callback,
                endpoint: $this->formatAdAccountId($adAccountId).'/adsets',
                query: $query,
            );
        }

        /**
         * @param string $objectId
         * @param array $params
         * @param int $limit
         * @return array
         * @throws GuzzleException
         */
        public function getInsightsAll(
            string $objectId,
            array  $params = [],
            int    $limit = 100,
        ): array
        {
            $data = [];
            $this->getInsightsAllAndProcess(
                callback: function ($items) use (&$data) {
                    $data = array_merge($data, $items);
                },
                objectId: $objectId,
                params: $params,
                limit: $limit,
            );

            return ['data' => $data];
        }

        /**
         * @param callable $callback
         * @param string $objectId
         * @param array $params
         * @param int $limit
         * @return void
         * @throws GuzzleException
         */
        public function getInsightsAllAndProcess(
            callable $callback,
            string   $objectId,
            array    $params = [],
            int      $limit = 100,
        ): void
        {
            $params['limit'] = min($limit, 100);
            $this->fetchAllAndProcess(
                callback: $callback,
                endpoint: $objectId.'/insights',
                query: $params,
            );
        }

        /**
         * Get ad creatives for a specific ad account.
         *
         * @see https://developers.facebook.com/docs/marketing-api/reference/ad-account/adcreatives/
         *
         * @param string $adAccountId
         * @param string|CreativeField[]|string[]|null $creatriveFields
         * @param int $limit
         * @return array
         * @throws GuzzleException
         */
        public function getCreatives(
            string            $adAccountId,
            string|array|null $creatriveFields = null, // Comma-separated list of fields
            int               $limit = 100,
            array             $additionalParams = [],
        ): array
        {
            $creatives = [];
            $this->getCreativesAndProcess(
                callback: function ($data) use (&$creatives) {
                    $creatives = array_merge($creatives, $data);
                },
                adAccountId: $adAccountId,
                creatriveFields: $creatriveFields,
                limit: $limit,
                additionalParams: $additionalParams,
            );

            return ['data' => $creatives];
        }

        /**
         * @param callable $callback
         * @param string $adAccountId
         * @param string|array|null $creatriveFields
         * @param int $limit
         * @param array $additionalParams
         * @return void
         * @throws GuzzleException
         */
        public function getCreativesAndProcess(
            callable          $callback,
            string            $adAccountId,
            string|array|null $creatriveFields = null,
            int               $limit = 100,
            array             $additionalParams = [],
        ): void
        {
            $query = [
                'fields' => $creatriveFields ?
                    (
                    is_array($creatriveFields) ?
                        implode(',', array_map(fn($field) => ($field instanceof CreativeField ? $field->value : $field), $creatriveFields)) :
                        $creatriveFields
                    ) :
                    CreativeField::toCommaSeparatedList(),
                'limit'  => min($limit, 100),
            ];

            if (!empty($additionalParams)) {
                $query = array_merge($query, $additionalParams);
            }

            $this->fetchAllAndProcess(
                callback: $callback,
                endpoint: $this->formatAdAccountId($adAccountId).'/adcreatives',
                query: $query,
            );
        }

        /**
         * @param string $adAccountId
         * @param string|CreativeField[]|string[]|null $creatriveFields
         * @param int $limit
         * @param array $additionalParams
         * @return array
         * @throws GuzzleException
         */
        public function getCreativesAll(
            string            $adAccountId,
            string|array|null $creatriveFields = null,
            int               $limit = 100,
            array             $additionalParams = [],
        ): array
        {
            $creatives = [];
            $this->getCreativesAllAndProcess(
                callback: function ($data) use (&$creatives) {
                    $creatives = array_merge($creatives, $data);
                },
                adAccountId: $adAccountId,
                creatriveFields: $creatriveFields,
                limit: $limit,
                additionalParams: $additionalParams,
            );

            return ['data' => $creatives];
        }

        /**
         * @param callable $callback
         * @param string $adAccountId
         * @param string|CreativeField[]|string[]|null $creatriveFields
         * @param int $limit
         * @param array $additionalParams
         * @return void
         * @throws GuzzleException
         */
        public function getCreativesAllAndProcess(
            callable          $callback,
            string            $adAccountId,
            string|array|null $creatriveFields = null,
            int               $limit = 100,
            array             $additionalParams = [],
        ): void
        {
            $query = [
                'fields' => $creatriveFields ? (is_array($creatriveFields) ? implode(',', array_map(fn($field) => ($field instanceof CreativeField ? $field->value : $field), $creatriveFields)) : $creatriveFields) : CreativeField::toCommaSeparatedList(),
                'limit'  => min($limit, 100),
            ];

            if (!empty($additionalParams)) {
                $query = array_merge($query, $additionalParams);
            }

            $this->fetchAllAndProcess(
                callback: $callback,
                endpoint: $this->formatAdAccountId($adAccountId).'/adcreatives',
                query: $query,
            );
        }

        /**
         * Get all Instagram Business account IDs and Pages the user administers.
         *
         * @see https://developers.facebook.com/docs/instagram-api/getting-started/
         * @note Instagram accounts must be linked to a Facebook Page to be returned.
         *
         * @param array $permissions Array of PagePermission enums to specify fields.
         * @param int $limit
         * @return array Array with 'pages' and 'instagram_accounts'.
         * @throws Exception|GuzzleException
         */
        public function getInstagramBusinessAccounts(
            array $permissions = [
                PagePermission::PAGES_SHOW_LIST,
                PagePermission::BUSINESS_MANAGEMENT,
            ],
            int   $limit = 100,
        ): array
        {
            // Combine fields from permissions, ensuring instagram_business_account is included
            $fields = array_unique(array_filter(array_map(
                fn($perm) => $perm->fields(),
                $permissions
            )));

            $pages = [];
            $instagramAccounts = [];

            try {
                $this->fetchAllAndProcess(
                    callback: function ($data) use (&$pages, &$instagramAccounts) {
                        foreach ($data as $page) {
                            $pages[] = [
                                'page_id'                    => $page['id'],
                                'page_name'                  => $page['name'],
                                'is_published'               => $page['is_published'] ?? true,
                                'restrictions'               => $page['restrictions'] ?? [],
                                'business'                   => $page['business'] ?? null,
                                'created_by'                 => $page['created_by'] ?? null,
                                'instagram_business_account' => $page['instagram_business_account']['id'] ?? null
                            ];
                            if (isset($page['instagram_business_account']['id'])) {
                                $instagramAccounts[] = [
                                    'page_id'      => $page['id'],
                                    'page_name'    => $page['name'],
                                    'instagram_id' => $page['instagram_business_account']['id']
                                ];
                            }
                        }
                    },
                    endpoint: 'me/accounts',
                    query: ['fields' => implode(',', $fields), 'limit' => 50],
                );

                if (empty($pages)) {
                    throw new Exception('No Pages found. Verify `pages_show_list` and `business_management` permissions, and user roles.');
                }

                return [
                    'pages'              => $pages,
                    'instagram_accounts' => $instagramAccounts
                ];
            } catch (Exception $e) {
                if (str_contains($e->getMessage(), 'Tried accessing nonexisting field')) {
                    throw new Exception('Failed to access fields. Ensure the token has instagram_basic, pages_show_list, and business_management permissions, and Pages are linked to Instagram Business accounts.');
                }
                throw $e;
            }
        }

        /**
         * Get media objects (posts, stories, reels) for an Instagram Business account.
         *
         * @see https://developers.facebook.com/docs/instagram-api/reference/ig-user/media/
         *
         * @param string $igUserId The Instagram User ID.
         * @param string|InstagramMediaField[]|string[]|null $mediaFields
         * @param int $limit Number of results per page (max 100).
         * @return array List of media objects.
         * @throws GuzzleException
         * @throws Exception
         */
        public function getInstagramMedia(
            string            $igUserId,
            string|array|null $mediaFields = null, // Comma-separated list of fields
            int               $limit = 100,
            array             $additionalParams = [],
        ): array
        {
            $media = [];
            $this->getInstagramMediaAndProcess(
                callback: function ($data) use (&$media) {
                    $media = array_merge($media, $data);
                },
                igUserId: $igUserId,
                mediaFields: $mediaFields,
                limit: $limit,
                additionalParams: $additionalParams,
            );

            return ['data' => $media];
        }

        /**
         * @param callable $callback
         * @param string $igUserId
         * @param string|array|null $mediaFields
         * @param int $limit
         * @param array $additionalParams
         * @return void
         * @throws GuzzleException
         */
        public function getInstagramMediaAndProcess(
            callable          $callback,
            string            $igUserId,
            string|array|null $mediaFields = null,
            int               $limit = 100,
            array             $additionalParams = [],
        ): void
        {
            $query = [
                'fields' => $mediaFields ?
                    (
                    is_array($mediaFields) ?
                        implode(',', array_map(fn($field) => ($field instanceof InstagramMediaField ? $field->value : $field), $mediaFields)) :
                        $mediaFields
                    ) :
                    InstagramMediaField::toCommaSeparatedList(),
                'limit'  => min($limit, 100)
            ];

            if (!empty($additionalParams)) {
                $query = array_merge($query, $additionalParams);
            }

            $this->fetchAllAndProcess(
                callback: $callback,
                endpoint: $igUserId."/media",
                query: $query,
            );
        }

        /**
         * Alias of getInstagramMedias() to maintain compatibility with ambiguous object names.
         *
         * @param string $igUserId The Instagram User ID.
         * @param string|InstagramMediaField[]|string[]|null $mediaFields
         * @param int $limit Number of results per page (max 100).
         * @return array List of media objects.
         * @throws GuzzleException
         * @throws Exception
         */
        public function getInstagramPosts(
            string            $igUserId,
            string|array|null $mediaFields = null, // Comma-separated list of fields
            int               $limit = 100,
            array             $additionalParams = [],
        ): array
        {
            return $this->getInstagramMedia(
                igUserId: $igUserId,
                mediaFields: $mediaFields,
                limit: $limit,
                additionalParams: $additionalParams,
            );
        }

        /**
         * Get performance metrics for a specific Instagram post, reel, or story.
         *
         * @see https://developers.facebook.com/docs/instagram-api/reference/ig-media/insights/
         * @note Metrics vary by media type (e.g., REELs have 'plays', while IMAGEs don't).
         *
         * @param string $mediaId The Instagram media ID.
         * @param MediaType|MediaProductType $mediaType
         * @param int $limit
         * @param MetricSet $metricSet
         * @param array $customMetrics
         * @param array<string, mixed>|null $mediaData
         * @return array Insights data.
         * @throws Exception
         */
        public function getInstagramMediaInsights(
            string                     $mediaId,
            MediaType|MediaProductType $mediaType = MediaType::CAROUSEL_ALBUM,
            int                        $limit = 100,
            MetricSet                  $metricSet = MetricSet::BASIC,
            array                      $customMetrics = [],
            ?array                     $mediaData = null,
        ): array
        {
            $metricsToTry = !empty($customMetrics) ? $customMetrics : explode(',', $this->resolveMetrics($metricSet, $customMetrics, $mediaType->insightsFields($metricSet)));
            $assetData = $mediaData ?? [];
            if ($mediaType instanceof MediaType && empty($assetData['media_type'])) {
                $assetData['media_type'] = $mediaType->value;
            }
            if ($mediaType instanceof MediaProductType && empty($assetData['media_product_type'])) {
                $assetData['media_product_type'] = $mediaType->value;
            }
            $metricsToTry = $this->filterInstagramMediaMetricsForAsset($metricsToTry, $assetData, $mediaId);
            if ($metricsToTry === []) {
                return ['data' => []];
            }
            $limit = min($limit, 100);

            try {
                $res = $this->executeMediaInsightsRequest($mediaId, $metricsToTry, $limit);
                if ($res && !empty($res['data'])) {
                    return $res;
                }
            } catch (Exception $e) {
                if (!$this->isMetricError($e)) {
                    throw new Exception("Failed to retrieve insights for media ID $mediaId: ".$e->getMessage());
                }
                $this->logWarning("First attempt for IG Media $mediaId FAILED with error #100. Switching to incremental search.");
            }

            $results = ['data' => []];
            foreach ($metricsToTry as $metric) {
                try {
                    $resSingle = $this->executeMediaInsightsRequest($mediaId, [$metric], $limit);
                    if ($resSingle && !empty($resSingle['data'])) {
                        $results['data'] = array_merge($results['data'], $resSingle['data']);
                    }
                } catch (Exception $eInner) {
                    $this->logWarning("IG API: Metric '$metric' skipped for Media $mediaId (unsupported for this media type)");
                }
            }

            return $results;
        }

        protected function executeMediaInsightsRequest(string $mediaId, array $metrics, int $limit = 100): array
        {
            $query = [
                'metric' => implode(',', $metrics),
                'limit'  => $limit,
                'period' => MetricPeriod::LIFETIME->value
            ];

            $insights = [];
            $this->fetchAllAndProcess(
                callback: function ($data) use (&$insights) {
                    $insights = array_merge($insights, $data);
                },
                endpoint: $mediaId."/insights",
                query: $query,
            );

            return ['data' => $insights];
        }

        /**
         * Get performance insights for a Facebook Page.
         *
         * @see https://developers.facebook.com/docs/graph-api/reference/page/insights/
         *
         * @param string $pageId
         * @param string|null $since
         * @param string|null $until
         * @return array Insights data.
         * @throws GuzzleException
         * @throws Exception
         */
        public function getFacebookPageInsights(
            string    $pageId,
            ?string   $since = null,
            ?string   $until = null,
            MetricSet $metricSet = MetricSet::BASIC,
            array     $customMetrics = [],
        ): array
        {
            $insights = [];
            $this->getFacebookPageInsightsAndProcess(
                callback: function ($data) use (&$insights) {
                    $insights = array_merge($insights, $data);
                },
                pageId: $pageId,
                since: $since,
                until: $until,
                metricSet: $metricSet,
                customMetrics: $customMetrics
            );

            return ['data' => $insights];
        }

        public function getFacebookPageInsightsAndProcess(
            callable  $callback,
            string    $pageId,
            ?string   $since = null,
            ?string   $until = null,
            MetricSet $metricSet = MetricSet::BASIC,
            array     $customMetrics = [],
        ): void
        {
            $metricsToTry = !empty($customMetrics) ? $customMetrics : explode(',', (string)$this->resolveMetrics($metricSet, $customMetrics, PagePermission::PAGES_SHOW_LIST->insightsFields($metricSet)));

            $deprecatedMap = [
                'page_impressions_unique' => 'page_total_media_view_unique',
                'page_impressions' => 'page_total_media_view_unique',
                'page_fans' => 'page_follows',
                'page_fan_adds_unique' => 'page_follows',
                'page_engaged_users' => 'page_post_engagements',
                'page_posts_impressions' => 'page_total_media_view_unique',
                'page_posts_impressions_unique' => 'page_total_media_view_unique',
                'page_consumptions' => 'page_post_engagements',
                'page_consumptions_unique' => 'page_post_engagements',
                'page_places_checkin_total' => 'page_actions_post_reactions_total',
                'page_places_checkin_total_unique' => 'page_actions_post_reactions_total',
            ];

            foreach ($metricsToTry as $k => $m) {
                $m = trim((string)$m);
                if (isset($deprecatedMap[$m])) {
                    $metricsToTry[$k] = $deprecatedMap[$m];
                }
            }
            $metricsToTry = array_values(array_unique(array_filter($metricsToTry)));


            try {
                $this->executePageInsightsRequestAndProcess($callback, $pageId, $since, $until, $metricsToTry);
            } catch (Exception $e) {
                if (!$this->isMetricError($e)) throw $e;
                $this->logWarning("First attempt for Page $pageId FAILED with error #100. Switching to incremental search.");

                foreach ($metricsToTry as $metric) {
                    try {
                        $this->executePageInsightsRequestAndProcess($callback, $pageId, $since, $until, [$metric]);
                    } catch (Exception $eInner) {
                        $this->logError("FB API: Metric '$metric' FAILED for Page $pageId: ".$eInner->getMessage());
                    }
                }
            }
        }

        protected function executePageInsightsRequestAndProcess(callable $callback, string $pageId, ?string $since, ?string $until, array $metrics): void
        {
            $query = [
                'metric' => implode(',', $metrics),
                'period' => MetricPeriod::DAY->value,
                'fields' => 'name,period,values',
            ];

            if ($since) $query['since'] = Carbon::parse($since)->format('Y-m-d');
            if ($until) $query['until'] = Carbon::parse($until)->addDay()->format('Y-m-d');

            $this->fetchAllAndProcess(
                callback: $callback,
                endpoint: $pageId."/insights",
                query: $query,
                tokenSample: TokenSample::PAGE,
            );
        }

        protected function executePageInsightsRequest(string $pageId, ?string $since, ?string $until, array $metrics): array
        {
            $query = [
                'metric' => implode(',', $metrics),
                'period' => MetricPeriod::DAY->value,
                'fields' => 'name,period,values',
            ];

            if ($since) $query['since'] = Carbon::parse($since)->format('Y-m-d');
            if ($until) $query['until'] = Carbon::parse($until)->addDay()->format('Y-m-d');

            $response = $this->performRequest(
                method: 'GET',
                endpoint: $pageId."/insights",
                query: $query,
                sleep: $this->sleep,
                tokenSample: TokenSample::PAGE,
            );

            return json_decode($response->getBody()->getContents(), true);
        }

        protected function isMetricError(Exception $e): bool
        {
            $msg = $e->getMessage();

            return (stripos($msg, '(#100)') !== false && (
                    stripos($msg, 'insights metric') !== false ||
                    stripos($msg, 'param is not valid') !== false ||
                    stripos($msg, 'must be one of the following values') !== false
                ));
        }

        protected function logWarning(string $message): void
        {
            if ($this->logger) $this->logger->warning($message);
            else error_log("FB SDK WARNING: $message");
        }

        protected function logError(string $message): void
        {
            if ($this->logger) $this->logger->error($message);
            else error_log("FB SDK ERROR: $message");
        }

        protected function logInfo(string $message): void
        {
            if ($this->logger) $this->logger->info($message);
        }

        /**
         * Get performance insights for a specific Facebook Page post.
         *
         * @see https://developers.facebook.com/docs/graph-api/reference/post/insights/
         *
         * @param string $postId
         * @param int $limit
         * @param MetricSet $metricSet
         * @param array $customMetrics
         * @param array|null $postData
         * @return array Insights data.
         * @throws Exception
         */
        public function getFacebookPostInsights(
            string    $postId,
            int       $limit = 100,
            MetricSet $metricSet = MetricSet::BASIC,
            array     $customMetrics = [],
            ?array    $postData = null,
        ): array
        {

            $metrics = $this->resolveMetrics($metricSet, $customMetrics, FacebookPostPermission::DEFAULT->insightsFields($metricSet));
            $metricsToTry = array_values(array_filter(array_map('trim', explode(',', $metrics))));
            $metricsToTry = $this->filterFacebookPostMetricsForAsset($metricsToTry, $postData, $postId);
            if ($metricsToTry === []) {
                return ['data' => []];
            }
            $metrics = implode(',', $metricsToTry);

            $originalRequested = array_map('trim', explode(',', $metrics));

            // Simple mapping table for FB -> IG/Reel metrics
            $mapping = [
                'post_impressions_unique'      => ['reach', 'impressions'],
                'post_impressions'             => ['impressions', 'reach'],
                'post_engagements'             => ['total_interactions', 'likes'],
                'post_reactions_by_type_total' => ['likes', 'total_interactions'],
                'post_media_view'              => ['views', 'plays'],
                'post_video_views'             => ['video_views', 'plays'],
                'post_video_avg_time_watched'  => ['ig_reels_avg_watch_time', 'video_avg_time_watched'],
                'post_clicks'                  => ['navigation'],
            ];

            try {
                return $this->executePostInsightsRequest($postId, $metrics, $limit);
            } catch (Exception $e) {
                if (!$this->isMetricError($e)) throw $e;
                $this->logWarning("First attempt for Post $postId FAILED with error #100. Switching to incremental search.");

                // Try to extract allowed metrics from error message
                $msg = $e->getMessage();
                if (stripos($msg, 'must be one of the following values:') !== false) {
                    $parts = explode('must be one of the following values:', $msg);
                    if (isset($parts[1])) {
                        $metaAllowed = array_map('trim', explode(',', (string)$parts[1]));

                        $filteredMetrics = [];
                        foreach ($originalRequested as $req) {
                            // 1. Exact match (rare in this scenario)
                            if (in_array($req, $metaAllowed)) {
                                $filteredMetrics[] = $req;
                                continue;
                            }
                            // 2. Map via table
                            if (isset($mapping[$req])) {
                                foreach ($mapping[$req] as $candidate) {
                                    if (in_array($candidate, $metaAllowed)) {
                                        $filteredMetrics[] = $candidate;
                                        break;
                                    }
                                }
                                continue;
                            }
                            // 3. Try removing post_ prefix
                            $noPrefix = str_replace('post_', '', $req);
                            if (in_array($noPrefix, $metaAllowed)) {
                                $filteredMetrics[] = $noPrefix;
                            }
                        }
                        if (!empty($filteredMetrics)) {
                            $metrics = implode(',', array_unique($filteredMetrics));
                        }
                    }
                }
            }

            $metricsArray = array_map('trim', explode(',', $metrics));
            $results = ['data' => []];


            foreach ($metricsArray as $metric) {
                try {
                    $resSingle = $this->executePostInsightsRequest($postId, $metric, $limit);
                    if ($resSingle && !empty($resSingle['data'])) {
                        // If this was a fallback metric, alias it back to original name if needed
                        foreach ($mapping as $original => $candidates) {
                            if (in_array($metric, $candidates) && in_array($original, $originalRequested)) {
                                foreach ($resSingle['data'] as &$item) {
                                    if ($item['name'] === $metric) {
                                        $item['name'] = $original;
                                        $item['fallback_from'] = $metric;
                                    }
                                }
                                break;
                            }
                        }
                        // Handle prefix removal fallback mapping back
                        foreach ($originalRequested as $orig) {
                            if (str_replace('post_', '', $orig) === $metric) {
                                foreach ($resSingle['data'] as &$item) {
                                    if ($item['name'] === $metric) {
                                        $item['name'] = $orig;
                                    }
                                }
                            }
                        }

                        $results['data'] = array_merge($results['data'], $resSingle['data']);
                    }
                } catch (Exception $eInner) {
                    // If it's a fallback search, log as warning to avoid cluttering logs
                    $this->logWarning("FB API: Metric '$metric' skipped for Post $postId (unsupported for this media type)");
                }
            }

            return $results;
        }

        /**
         * @param array<int, string> $metrics
         * @param array<string, mixed>|null $postData
         * @return array<int, string>
         */
        protected function filterFacebookPostMetricsForAsset(array $metrics, ?array $postData, string $postId): array
        {
            $unsupported = FacebookInsightMetricGuard::resolveUnsupportedMetrics($postData);
            if ($unsupported === []) {
                return array_values(array_unique(array_filter(array_map('trim', $metrics))));
            }

            $filtered = [];
            foreach ($metrics as $metric) {
                $metric = trim((string)$metric);
                if ($metric === '') {
                    continue;
                }
                if (in_array($metric, $unsupported, true)) {
                    $mediaType = strtoupper(trim((string)($postData['media_type'] ?? $postData['type'] ?? 'unknown')));
                    $mediaProductType = strtoupper(trim((string)($postData['media_product_type'] ?? 'unknown')));
                    $this->logInfo("FB API: Metric '$metric' prefiltered for Post $postId (media_type={$mediaType}, media_product_type={$mediaProductType}).");
                    continue;
                }
                $filtered[] = $metric;
            }

            return array_values(array_unique($filtered));
        }

        /**
         * @param array<int, string> $metrics
         * @param array<string, mixed>|null $mediaData
         * @return array<int, string>
         */
        protected function filterInstagramMediaMetricsForAsset(array $metrics, ?array $mediaData, string $mediaId): array
        {
            $unsupported = FacebookInsightMetricGuard::resolveUnsupportedMetrics($mediaData);
            if ($unsupported === []) {
                return array_values(array_unique(array_filter(array_map('trim', $metrics))));
            }

            $mediaType = strtoupper(trim((string)($mediaData['media_type'] ?? $mediaData['type'] ?? 'unknown')));
            $mediaProductType = strtoupper(trim((string)($mediaData['media_product_type'] ?? 'unknown')));
            $filtered = [];
            foreach ($metrics as $metric) {
                $metric = trim((string)$metric);
                if ($metric === '') {
                    continue;
                }
                if (in_array($metric, $unsupported, true)) {
                    $this->logInfo("IG API: Metric '$metric' prefiltered for Media $mediaId (media_type={$mediaType}, media_product_type={$mediaProductType}).");
                    continue;
                }
                $filtered[] = $metric;
            }

            return array_values(array_unique($filtered));
        }

        protected function executePostInsightsRequest(string $postId, string $metrics, int $limit = 100): array
        {
            $query = [
                'metric' => $metrics,
                'period' => MetricPeriod::LIFETIME->value,
                'limit'  => min($limit, 100),
                'fields' => 'name,period,values',
            ];

            $insights = [];
            $this->fetchAllAndProcess(
                callback: function ($data) use (&$insights) {
                    $insights = array_merge($insights, $data);
                },
                endpoint: "".$postId."/insights",
                query: $query,
                tokenSample: TokenSample::PAGE,
            );

            return ['data' => $insights];
        }

        /**
         * Get performance insights for an Ad Account.
         *
         * @see https://developers.facebook.com/docs/marketing-api/reference/ad-account/insights/
         *
         * @param string $adAccountId
         * @param int $limit
         * @param MetricBreakdown|array|null $metricBreakdown
         * @return array Insights data.
         * @throws GuzzleException
         * @throws Exception
         */
        public function getAdAccountInsights(
            string                            $adAccountId,
            int                               $limit = 100,
            MetricBreakdown|string|array|null $metricBreakdown = null,
            MetricSet                         $metricSet = MetricSet::BASIC,
            array                             $additionalParams = [],
            array                             $customMetrics = [],
        ): array
        {

            $metrics = $this->resolveMetrics($metricSet, $customMetrics, AdAccountPermission::DEFAULT->insightsFields($metricSet));

            if ($metricSet !== MetricSet::CUSTOM && $metricBreakdown && !$this->isValidMetricBreakdown($metricBreakdown, explode(',', $metrics))) {
                throw new InvalidArgumentException('Invalid metric breakdown provided for '.$metrics.'.');
            }

            $query = array_merge([
                'level'             => 'account', 'fields' => $metrics,
                'limit'             => min($limit, 100),
                'time_increment'    => 1, // Ensure daily breakdown
                'action_breakdowns' => 'action_type', // Default breakdown for actions
            ], $additionalParams);

            if ($metricBreakdown !== null && !empty($metricBreakdown)) {
                $query['breakdowns'] = $this->resolveBreakdowns($metricBreakdown);
            } elseif ($metricBreakdown === null) {
                $query['breakdowns'] = implode(',', array_map(function ($b) {
                    return $b->value;
                }, MarketingMetric::IMPRESSIONS->allowedBreakdowns()[0]));
            }
            // If $metricBreakdown === [] or false, no breakdowns param is sent (true unbroken query)

            try {
                return $this->executeMarketingInsightsRequest($adAccountId, $query);
            } catch (Exception $e) {
                if (!$this->isMarketingMetricError($e)) throw $e;
                $this->logWarning("First attempt for Ad Account $adAccountId FAILED. Switching to incremental search.");
            }

            $metricsArray = explode(',', $metrics);
            $results = ['data' => []];
            foreach ($metricsArray as $metric) {
                try {
                    $query['fields'] = $metric;
                    $resSingle = $this->executeMarketingInsightsRequest($adAccountId, $query);
                    if ($resSingle && !empty($resSingle['data'])) {
                        $results['data'] = array_merge($results['data'], $resSingle['data']);
                    }
                } catch (Exception $eInner) {
                    $this->logError("Marketing API: Metric '$metric' FAILED for $adAccountId: ".$eInner->getMessage());
                }
            }

            return $results;
        }

        /**
         * Get performance insights for multiple campaigns from the Ad Account Insights endpoint.
         *
         * @see https://developers.facebook.com/docs/marketing-api/reference/ad-account/insights/
         * @note Using 'level=campaign' allows retrieving insights for all campaigns in a single request.
         * @note This is much more efficient than fetching insights for each campaign individually.
         *
         * @param string $adAccountId The Ad Account ID.
         * @param array $campaignIds List of Campaign IDs to filter by.
         * @param int $limit Number of results per page (max 100).
         * @param MetricBreakdown|array|null $metricBreakdown Optional breakdown (e.g., age, gender).
         * @return array Insights data.
         * @throws GuzzleException
         * @throws Exception
         */
        public function getCampaignInsightsFromAdAccount(
            string                            $adAccountId,
            array                             $campaignIds = [],
            int                               $limit = 100,
            MetricBreakdown|string|array|null $metricBreakdown = null,
            array                             $additionalParams = [],
            MetricSet                         $metricSet = MetricSet::BASIC,
            array                             $customMetrics = [],
        ): array
        {
            $metrics = $this->resolveMetrics($metricSet, $customMetrics, CampaignPermission::DEFAULT->insightsFields($metricSet));
            if ($metricSet !== MetricSet::CUSTOM) {
                $metrics .= ',campaign_id';
            }

            if ($metricSet !== MetricSet::CUSTOM && $metricBreakdown && !$this->isValidMetricBreakdown($metricBreakdown, explode(',', $metrics))) {
                throw new InvalidArgumentException('Invalid metric breakdown provided for '.$metrics.'.');
            }

            $query = array_merge([
                'level'             => 'campaign',
                'fields'            => $metrics,
                'limit'             => min($limit, 100),
                'time_increment'    => 1, // Ensure daily breakdown
                'action_breakdowns' => 'action_type', // Default breakdown for actions
            ], $additionalParams);

            if (!empty($campaignIds)) {
                $query['filtering'] = json_encode([
                    [
                        'field'    => 'campaign.id',
                        'operator' => 'IN',
                        'value'    => $campaignIds
                    ]
                ]);
            }

            if ($metricBreakdown !== null && !empty($metricBreakdown)) {
                $query['breakdowns'] = $this->resolveBreakdowns($metricBreakdown);
            } elseif ($metricBreakdown === null) {
                $query['breakdowns'] = implode(',', array_map(function ($b) {
                    return $b->value;
                }, MarketingMetric::IMPRESSIONS->allowedBreakdowns()[0]));
            }

            try {
                return $this->executeMarketingInsightsRequest($adAccountId, $query);
            } catch (Exception $e) {
                if (!$this->isMarketingMetricError($e)) throw $e;
                $this->logWarning("First attempt for Campaign Insights of $adAccountId FAILED. Switching to incremental search.");
            }

            $metricsArray = explode(',', $metrics);
            $results = ['data' => []];
            foreach ($metricsArray as $metric) {
                if ($metric === 'campaign_id') continue;
                try {
                    $query['fields'] = $metric.',campaign_id';
                    $resSingle = $this->executeMarketingInsightsRequest($adAccountId, $query);
                    if ($resSingle && !empty($resSingle['data'])) {
                        $results['data'] = array_merge($results['data'], $resSingle['data']);
                    }
                } catch (Exception $eInner) {
                    $this->logError("Marketing API: Metric '$metric' FAILED for $adAccountId: ".$eInner->getMessage());
                }
            }

            return $results;
        }

        protected function executeMarketingInsightsRequest(string $adAccountId, array $query): array
        {
            $insights = [];
            $this->executeMarketingInsightsRequestAndProcess(
                callback: function ($data) use (&$insights) {
                    $insights = array_merge($insights, $data);
                },
                adAccountId: $adAccountId,
                query: $query,
            );

            return ['data' => $insights];
        }

        /**
         * @param callable $callback
         * @param string $adAccountId
         * @param array $query
         * @return void
         * @throws GuzzleException
         */
        protected function executeMarketingInsightsRequestAndProcess(
            callable $callback,
            string   $adAccountId,
            array    $query
        ): void
        {
            $this->fetchAllAndProcess(
                callback: $callback,
                endpoint: $this->formatAdAccountId($adAccountId).'/insights',
                query: $query,
            );
        }

        protected function isMarketingMetricError(Exception $e): bool
        {
            $msg = $e->getMessage();

            return (stripos($msg, '(#100)') !== false && (stripos($msg, 'is not a valid') !== false || stripos($msg, 'not valid') !== false));
        }

        /**
         * Get performance insights for multiple ad sets from the Ad Account Insights endpoint.
         *
         * @see https://developers.facebook.com/docs/marketing-api/reference/ad-account/insights/
         * @note Using 'level=adset' allows retrieving insights for all ad sets in a single request.
         *
         * @param string $adAccountId The Ad Account ID.
         * @param array $adsetIds List of Ad Set IDs to filter by.
         * @param int $limit Number of results per page (max 100).
         * @param MetricBreakdown|array|null $metricBreakdown Optional breakdown (e.g., age, gender).
         * @return array Insights data.
         * @throws GuzzleException
         * @throws Exception
         */
        public function getAdsetInsightsFromAdAccount(
            string                            $adAccountId,
            array                             $adsetIds = [],
            int                               $limit = 100,
            MetricBreakdown|string|array|null $metricBreakdown = null,
            array                             $additionalParams = [],
            MetricSet                         $metricSet = MetricSet::BASIC,
            array                             $customMetrics = [],
        ): array
        {
            $metrics = $this->resolveMetrics($metricSet, $customMetrics, AdsetPermission::DEFAULT->insightsFields($metricSet));
            if ($metricSet !== MetricSet::CUSTOM) {
                $metrics .= ',adset_id,campaign_id';
            }

            if ($metricSet !== MetricSet::CUSTOM && $metricBreakdown && !$this->isValidMetricBreakdown($metricBreakdown, explode(',', $metrics))) {
                throw new InvalidArgumentException('Invalid metric breakdown provided for '.$metrics.'.');
            }

            $query = array_merge([
                'level'             => 'adset',
                'fields'            => $metrics,
                'limit'             => min($limit, 100),
                'time_increment'    => 1, // Ensure daily breakdown
                'action_breakdowns' => 'action_type', // Default breakdown for actions
            ], $additionalParams);

            if (!empty($adsetIds)) {
                $query['filtering'] = json_encode([
                    [
                        'field'    => 'adset.id',
                        'operator' => 'IN',
                        'value'    => $adsetIds
                    ]
                ]);
            }

            if ($metricBreakdown !== null && !empty($metricBreakdown)) {
                $query['breakdowns'] = $this->resolveBreakdowns($metricBreakdown);
            } elseif ($metricBreakdown === null) {
                $query['breakdowns'] = implode(',', array_map(function ($b) {
                    return $b->value;
                }, MarketingMetric::IMPRESSIONS->allowedBreakdowns()[0]));
            }

            try {
                return $this->executeMarketingInsightsRequest($adAccountId, $query);
            } catch (Exception $e) {
                if (!$this->isMarketingMetricError($e)) throw $e;
                $this->logWarning("First attempt for Ad Set Insights of $adAccountId FAILED. Switching to incremental search.");
            }

            $metricsArray = explode(',', $metrics);
            $results = ['data' => []];
            foreach ($metricsArray as $metric) {
                if (in_array($metric, ['adset_id', 'campaign_id'])) continue;
                try {
                    $query['fields'] = $metric.',adset_id,campaign_id';
                    $resSingle = $this->executeMarketingInsightsRequest($adAccountId, $query);
                    if ($resSingle && !empty($resSingle['data'])) {
                        $results['data'] = array_merge($results['data'], $resSingle['data']);
                    }
                } catch (Exception $eInner) {
                    $this->logError("Marketing API: Metric '$metric' FAILED for AdSet insights in $adAccountId: ".$eInner->getMessage());
                }
            }

            return $results;
        }

        /**
         * Get performance insights for multiple ads from the Ad Account Insights endpoint.
         *
         * @see https://developers.facebook.com/docs/marketing-api/reference/ad-account/insights/
         * @note Using 'level=ad' allows retrieving insights for all ads in a single request.
         *
         * @param string $adAccountId The Ad Account ID.
         * @param array $adIds List of Ad IDs to filter by.
         * @param int $limit Number of results per page (max 100).
         * @param MetricBreakdown|array|null $metricBreakdown Optional breakdown (e.g., age, gender).
         * @return array Insights data.
         * @throws GuzzleException
         * @throws Exception
         */
        public function getAdInsightsFromAdAccount(
            string                            $adAccountId,
            array                             $adIds = [],
            int                               $limit = 100,
            MetricBreakdown|string|array|null $metricBreakdown = null,
            array                             $additionalParams = [],
            MetricSet                         $metricSet = MetricSet::BASIC,
            array                             $customMetrics = [],
        ): array
        {
            $metrics = $this->resolveMetrics($metricSet, $customMetrics, AdPermission::DEFAULT->insightsFields($metricSet));
            if ($metricSet !== MetricSet::CUSTOM) {
                $metrics .= ',ad_id,adset_id,campaign_id,ad_name,adset_name,campaign_name,creative';
            }

            if ($metricSet !== MetricSet::CUSTOM && $metricBreakdown && !$this->isValidMetricBreakdown($metricBreakdown, explode(',', $metrics))) {
                throw new InvalidArgumentException('Invalid metric breakdown provided for '.$metrics.'.');
            }

            $query = array_merge([
                'level'             => 'ad',
                'fields'            => $metrics,
                'limit'             => min($limit, 100),
                'time_increment'    => 1, // Ensure daily breakdown
                'action_breakdowns' => 'action_type', // Default breakdown for actions
            ], $additionalParams);

            if (!empty($adIds)) {
                $query['filtering'] = json_encode([
                    [
                        'field'    => 'ad.id',
                        'operator' => 'IN',
                        'value'    => $adIds
                    ]
                ]);
            }

            if ($metricBreakdown !== null && !empty($metricBreakdown)) {
                $query['breakdowns'] = $this->resolveBreakdowns($metricBreakdown);
            } elseif ($metricBreakdown === null) {
                $query['breakdowns'] = implode(',', array_map(function ($b) {
                    return $b->value;
                }, MarketingMetric::IMPRESSIONS->allowedBreakdowns()[0]));
            }

            $insights = [];
            try {
                $this->fetchAllAndProcess(
                    callback: function ($data) use (&$insights) {
                        $insights = array_merge($insights, $data);
                    },
                    endpoint: ''.$this->formatAdAccountId($adAccountId).'/insights',
                    query: $query,
                );

                return ['data' => $insights];
            } catch (Exception $e) {
                throw new Exception("Failed to retrieve ad insights from Ad Account ".$adAccountId.": ".$e->getMessage());
            }
        }

        /**
         * Get performance insights for a specific Ad Campaign.
         *
         * @see https://developers.facebook.com/docs/marketing-api/reference/ad-campaign/insights/
         *
         * @param string $campaignId
         * @param int $limit
         * @param MetricBreakdown|array|null $metricBreakdown
         * @return array Insights data.
         * @throws GuzzleException
         * @throws Exception
         */
        public function getCampaignInsights(
            string                            $campaignId,
            int                               $limit = 100,
            MetricBreakdown|string|array|null $metricBreakdown = null,
            MetricSet                         $metricSet = MetricSet::BASIC,
            array                             $additionalParams = [],
            array                             $customMetrics = [],
        ): array
        {

            $metrics = $this->resolveMetrics($metricSet, $customMetrics, CampaignPermission::DEFAULT->insightsFields($metricSet));

            if ($metricSet !== MetricSet::CUSTOM && $metricBreakdown && !$this->isValidMetricBreakdown($metricBreakdown, explode(',', $metrics))) {
                throw new InvalidArgumentException('Invalid metric breakdown provided for '.$metrics.'.');
            }

            $query = array_merge([
                'fields'            => $metrics,
                'limit'             => min($limit, 100),
                'time_increment'    => 1, // Ensure daily breakdown
                'action_breakdowns' => 'action_type', // Default breakdown for actions
            ], $additionalParams);

            if ($metricBreakdown !== null && !empty($metricBreakdown)) {
                $query['breakdowns'] = $this->resolveBreakdowns($metricBreakdown);
            } elseif ($metricBreakdown === null) {
                $query['breakdowns'] = implode(',', array_map(function ($b) {
                    return $b->value;
                }, MarketingMetric::IMPRESSIONS->allowedBreakdowns()[0]));
            }
            // If $metricBreakdown === [] or false, no breakdowns param is sent (true unbroken query)

            $insights = [];
            try {
                $this->fetchAllAndProcess(
                    callback: function ($data) use (&$insights) {
                        $insights = array_merge($insights, $data);
                    },
                    endpoint: "".$campaignId."/insights",
                    query: $query,
                );

                return ['data' => $insights];
            } catch (Exception $e) {
                throw new Exception("Failed to retrieve insights for campaign ID ".$campaignId.": ".$e->getMessage());
            }
        }

        /**
         * Get performance insights for a specific Ad.
         *
         * @see https://developers.facebook.com/docs/marketing-api/reference/adgroup/insights/
         *
         * @param string $adId
         * @param int $limit
         * @param MetricBreakdown|array|null $metricBreakdown
         * @return array Insights data.
         * @throws GuzzleException
         * @throws Exception
         */
        public function getAdInsights(
            string                            $adId,
            int                               $limit = 100,
            MetricBreakdown|string|array|null $metricBreakdown = null,
            MetricSet                         $metricSet = MetricSet::BASIC,
            array                             $additionalParams = [],
            array                             $customMetrics = [],
        ): array
        {

            $metrics = $this->resolveMetrics($metricSet, $customMetrics, AdPermission::DEFAULT->insightsFields($metricSet));

            if ($metricSet !== MetricSet::CUSTOM && $metricBreakdown && !$this->isValidMetricBreakdown($metricBreakdown, explode(',', $metrics))) {
                throw new InvalidArgumentException('Invalid metric breakdown provided for '.$metrics.'.');
            }

            $query = array_merge([
                'fields'            => $metrics,
                'limit'             => min($limit, 100),
                'time_increment'    => 1, // Ensure daily breakdown
                'action_breakdowns' => 'action_type', // Default breakdown for actions
            ], $additionalParams);

            if ($metricBreakdown !== null && !empty($metricBreakdown)) {
                $query['breakdowns'] = $this->resolveBreakdowns($metricBreakdown);
            } elseif ($metricBreakdown === null) {
                $query['breakdowns'] = implode(',', array_map(function ($b) {
                    return $b->value;
                }, MarketingMetric::IMPRESSIONS->allowedBreakdowns()[0]));
            }
            // If $metricBreakdown === [] or false, no breakdowns param is sent (true unbroken query)

            $insights = [];
            try {
                $this->fetchAllAndProcess(
                    callback: function ($data) use (&$insights) {
                        $insights = array_merge($insights, $data);
                    },
                    endpoint: "".$adId."/insights",
                    query: $query,
                );

                return ['data' => $insights];
            } catch (Exception $e) {
                throw new Exception("Failed to retrieve insights for ad ID ".$adId.": ".$e->getMessage());
            }
        }

        /**
         * Get performance insights for a specific Ad Set.
         *
         * @see https://developers.facebook.com/docs/marketing-api/reference/ad-set/insights/
         *
         * @param string $adsetId
         * @param int $limit
         * @param MetricBreakdown|array|null $metricBreakdown
         * @return array Insights data.
         * @throws GuzzleException
         * @throws Exception
         */
        public function getAdsetInsights(
            string                            $adsetId,
            int                               $limit = 100,
            MetricBreakdown|string|array|null $metricBreakdown = null,
            MetricSet                         $metricSet = MetricSet::BASIC,
            array                             $additionalParams = [],
            array                             $customMetrics = [],
        ): array
        {

            $metrics = $this->resolveMetrics($metricSet, $customMetrics, AdsetPermission::DEFAULT->insightsFields($metricSet));

            if ($metricSet !== MetricSet::CUSTOM && $metricBreakdown && !$this->isValidMetricBreakdown($metricBreakdown, explode(',', $metrics))) {
                throw new InvalidArgumentException('Invalid metric breakdown provided for '.$metrics.'.');
            }

            $query = array_merge([
                'fields'            => $metrics,
                'limit'             => min($limit, 100),
                'time_increment'    => 1, // Ensure daily breakdown
                'action_breakdowns' => 'action_type', // Default breakdown for actions
            ], $additionalParams);

            if ($metricBreakdown !== null && !empty($metricBreakdown)) {
                $query['breakdowns'] = $this->resolveBreakdowns($metricBreakdown);
            } elseif ($metricBreakdown === null) {
                $query['breakdowns'] = implode(',', array_map(function ($b) {
                    return $b->value;
                }, MarketingMetric::IMPRESSIONS->allowedBreakdowns()[0]));
            }
            // If $metricBreakdown === [] or false, no breakdowns param is sent (true unbroken query)

            $insights = [];
            try {
                $this->fetchAllAndProcess(
                    callback: function ($data) use (&$insights) {
                        $insights = array_merge($insights, $data);
                    },
                    endpoint: "".$adsetId."/insights",
                    query: $query,
                );

                return ['data' => $insights];
            } catch (Exception $e) {
                throw new Exception("Failed to retrieve insights for adset ID ".$adsetId.": ".$e->getMessage());
            }
        }

        /**
         * Get performance insights for an Ad Creative.
         *
         * @see https://developers.facebook.com/docs/marketing-api/reference/ad-creative/
         *
         * @param string $creativeId
         * @param int $limit
         * @param MetricBreakdown|array|null $metricBreakdown
         * @return array Insights data.
         * @throws GuzzleException
         * @throws Exception
         */
        public function getCreativeInsights(
            string                            $creativeId,
            int                               $limit = 100,
            MetricBreakdown|string|array|null $metricBreakdown = null,
            MetricSet                         $metricSet = MetricSet::BASIC,
            array                             $additionalParams = [],
            array                             $customMetrics = [],
        ): array
        {

            $metrics = $this->resolveMetrics($metricSet, $customMetrics, CreativePermission::DEFAULT->insightsFields($metricSet));

            if ($metricSet !== MetricSet::CUSTOM && $metricBreakdown && !$this->isValidMetricBreakdown($metricBreakdown, explode(',', $metrics))) {
                throw new InvalidArgumentException('Invalid metric breakdown provided for '.$metrics.'.');
            }

            $query = array_merge([
                'fields'            => $metrics,
                'limit'             => min($limit, 100),
                'time_increment'    => 1, // Ensure daily breakdown
                'action_breakdowns' => 'action_type', // Default breakdown for actions
            ], $additionalParams);

            if ($metricBreakdown !== null && !empty($metricBreakdown)) {
                $query['breakdowns'] = $this->resolveBreakdowns($metricBreakdown);
            } elseif ($metricBreakdown === null) {
                $query['breakdowns'] = implode(',', array_map(function ($b) {
                    return $b->value;
                }, MarketingMetric::IMPRESSIONS->allowedBreakdowns()[0]));
            }
            // If $metricBreakdown === [] or false, no breakdowns param is sent (true unbroken query)

            $insights = [];
            try {
                $this->fetchAllAndProcess(
                    callback: function ($data) use (&$insights) {
                        $insights = array_merge($insights, $data);
                    },
                    endpoint: "".$creativeId."/insights",
                    query: $query,
                );

                return ['data' => $insights];
            } catch (Exception $e) {
                throw new Exception("Failed to retrieve insights for creative ID ".$creativeId.": ".$e->getMessage());
            }
        }

        /**
         * Get performance metrics for an Instagram Business account.
         *
         * @see https://developers.facebook.com/docs/instagram-api/reference/ig-user/insights/
         * @note 'since' must be within the last 2 years, and the range ('until' - 'since') cannot exceed 30 days.
         *
         * @param string $instagramAccountId
         * @param string $since
         * @param string $until
         * @param string $timezone
         * @param \BackedEnum|array|null $metrics
         * @param MetricGroup|null $metricGroup
         * @param MetricType|null $metricType
         * @param MetricPeriod|null $metricPeriod
         * @param MetricTimeframe|null $metricTimeframe
         * @param \BackedEnum|array|null $metricBreakdown
         * @return array Insights data.
         * @throws GuzzleException
         * @throws Exception
         */
        public function getInstagramAccountInsights(
            string                 $instagramAccountId,
            string                 $since,
            string                 $until,
            string                 $timezone = 'America/Caracas',
            \BackedEnum|array|null $metrics = null,
            ?MetricGroup           $metricGroup = null,
            ?MetricType            $metricType = null,
            ?MetricPeriod          $metricPeriod = null,
            ?MetricTimeframe       $metricTimeframe = null,
            \BackedEnum|array|null $metricBreakdown = null,
        ): array
        {
            $insights = [];
            $this->getInstagramAccountInsightsAndProcess(
                callback: function ($data) use (&$insights) {
                    $insights = array_merge($insights, $data);
                },
                instagramAccountId: $instagramAccountId,
                since: $since,
                until: $until,
                timezone: $timezone,
                metrics: $metrics,
                metricGroup: $metricGroup,
                metricType: $metricType,
                metricPeriod: $metricPeriod,
                metricTimeframe: $metricTimeframe,
                metricBreakdown: $metricBreakdown
            );

            return ['data' => $insights];
        }

        public function getInstagramAccountInsightsAndProcess(
            callable               $callback,
            string                 $instagramAccountId,
            string                 $since,
            string                 $until,
            string                 $timezone = 'America/Caracas',
            \BackedEnum|array|null $metrics = null,
            ?MetricGroup           $metricGroup = null,
            ?MetricType            $metricType = null,
            ?MetricPeriod          $metricPeriod = null,
            ?MetricTimeframe       $metricTimeframe = null,
            \BackedEnum|array|null $metricBreakdown = null,
        ): void
        {
            $metricsToTry = [];
            if ($metrics) {
                $metricsToTry = is_array($metrics) ? $metrics : [$metrics];
            } elseif ($metricGroup) {
                $metricsToTry = $metricGroup->getMetrics();
            }

            if (!$metricGroup && !$metrics) {
                throw new InvalidArgumentException('Either `metricGroup` or `metric` must be provided.');
            }

            if ($metrics && $metricType && !$this->isValidMetricType($metricType, $metrics)) {
                throw new InvalidArgumentException('Invalid metric type provided for metric.');
            }
            if ($metrics && $metricPeriod && !$this->isValidMetricPeriod($metricPeriod, $metrics)) {
                throw new InvalidArgumentException('Invalid metric period provided for metric.');
            }
            if ($metrics && $metricTimeframe && !$this->isValidMetricTimeframe($metricTimeframe, $metrics)) {
                throw new InvalidArgumentException('Invalid metric timeframe provided for metric.');
            }
            if ($metrics && $metricBreakdown && !$this->isValidMetricBreakdown($metricBreakdown, $metrics)) {
                throw new InvalidArgumentException('Invalid metric breakdown provided for metric.');
            }

            try {
                $this->executeInstagramAccountInsightsRequestAndProcess(
                    $callback, $instagramAccountId, $since, $until, $timezone, $metrics, $metricGroup, $metricType, $metricPeriod, $metricTimeframe, $metricBreakdown
                );

                return;
            } catch (Exception $e) {
                if (!$this->isMetricError($e)) {
                    throw new Exception("Failed to retrieve insights for account ID $instagramAccountId: ".$e->getMessage());
                }
                $this->logWarning("IG Account Insights for $instagramAccountId FAILED with error #100. Switching to incremental search.");
            }

            foreach ($metricsToTry as $metric) {
                try {
                    $this->executeInstagramAccountInsightsRequestAndProcess(
                        $callback, $instagramAccountId, $since, $until, $timezone, [$metric], null, $metricType, $metricPeriod, $metricTimeframe, $metricBreakdown
                    );
                } catch (Exception $eInner) {
                    $mValue = $metric instanceof InstagramAccountMetric ? $metric->value : (string)$metric;
                    $this->logError("IG API: Metric '$mValue' FAILED for Account $instagramAccountId: ".$eInner->getMessage());
                }
            }
        }

        protected function executeInstagramAccountInsightsRequest(
            string                 $instagramAccountId,
            string                 $since,
            string                 $until,
            string                 $timezone = 'America/Caracas',
            \BackedEnum|array|null $metrics = null,
            ?MetricGroup           $metricGroup = null,
            ?MetricType            $metricType = null,
            ?MetricPeriod          $metricPeriod = null,
            ?MetricTimeframe       $metricTimeframe = null,
            \BackedEnum|array|null $metricBreakdown = null,
        ): array
        {
            $insights = [];
            $this->executeInstagramAccountInsightsRequestAndProcess(
                callback: function ($data) use (&$insights) {
                    $insights = array_merge($insights, $data);
                },
                instagramAccountId: $instagramAccountId,
                since: $since,
                until: $until,
                timezone: $timezone,
                metrics: $metrics,
                metricGroup: $metricGroup,
                metricType: $metricType,
                metricPeriod: $metricPeriod,
                metricTimeframe: $metricTimeframe,
                metricBreakdown: $metricBreakdown
            );

            return ['data' => $insights];
        }

        protected function executeInstagramAccountInsightsRequestAndProcess(
            callable               $callback,
            string                 $instagramAccountId,
            string                 $since,
            string                 $until,
            string                 $timezone = 'America/Caracas',
            \BackedEnum|array|null $metrics = null,
            ?MetricGroup           $metricGroup = null,
            ?MetricType            $metricType = null,
            ?MetricPeriod          $metricPeriod = null,
            ?MetricTimeframe       $metricTimeframe = null,
            \BackedEnum|array|null $metricBreakdown = null,
        ): void
        {
            if (!$metricGroup && !$metrics) {
                throw new InvalidArgumentException('Either `metricGroup` or `metric` must be provided.');
            }

            if ($metrics) {
                $metricsArray = is_array($metrics) ? $metrics : [$metrics];
                foreach ($metricsArray as $m) {
                    if ($m instanceof Metric) {
                        if ($metricType && !empty($m->allowedMetricTypes()) && !in_array($metricType, $m->allowedMetricTypes())) {
                            throw new InvalidArgumentException("Invalid metric type provided for metric.");
                        }
                        if ($metricPeriod && !empty($m->allowedPeriods()) && !in_array($metricPeriod, $m->allowedPeriods())) {
                            throw new InvalidArgumentException("Invalid metric period provided for metric.");
                        }
                        if ($metricTimeframe && !in_array($metricTimeframe, $m->allowedTimeframes())) {
                            throw new InvalidArgumentException("Invalid metric timeframe provided for metric.");
                        }
                        if ($metricBreakdown) {
                            $breakdowns = is_array($metricBreakdown) ? $metricBreakdown : [$metricBreakdown];
                            $allowed = $m->allowedBreakdowns();
                            if (!empty($allowed)) {
                                $found = false;
                                $breakdownValues = array_map(fn($b) => $b->value, $breakdowns);
                                foreach ($allowed as $allowedGroup) {
                                    $allowedGroupValues = array_map(fn($b) => $b->value, $allowedGroup);
                                    if (count(array_diff($breakdownValues, $allowedGroupValues)) === 0 && count(array_diff($allowedGroupValues, $breakdownValues)) === 0) {
                                        $found = true;
                                        break;
                                    }
                                }
                                if (!$found) {
                                    throw new InvalidArgumentException("Invalid metric breakdown provided for metric.");
                                }
                            } else {
                                throw new InvalidArgumentException("Invalid metric breakdown provided for metric.");
                            }
                        }
                    }
                }
            }

            // The IG insights endpoint with metric_type=total_value requires Unix timestamps
            // for since/until. Date strings (Y-m-d) cause the API to return data:[] silently.
            $sinceTs = is_numeric($since) ? (int)$since : strtotime($since);
            $untilTs = is_numeric($until) ? (int)$until : (strtotime($until) + 86399); // end of day

            $query = [
                'fields' => 'name,period,total_value,values,title',
                'since'  => $sinceTs,
                'until'  => $untilTs,
            ];

            if ($metrics) {
                $metricsArray = is_array($metrics) ? $metrics : [$metrics];
                $query['metric'] = implode(',', array_map(fn($m) => $m instanceof \BackedEnum ? $m->value : $m, $metricsArray));
            } elseif ($metricGroup) {
                $query['metric'] = implode(',', array_map(fn($e) => $e->value, $metricGroup->getMetrics()));
            }

            if ($metricType) $query['metric_type'] = $metricType->value;
            if ($metricPeriod) $query['period'] = $metricPeriod->value;
            if ($timezone) $query['timezone'] = $timezone;
            if ($metricBreakdown) $query['breakdown'] = is_array($metricBreakdown) ? implode(',', array_map(fn($b) => $b->value, $metricBreakdown)) : $metricBreakdown->value;

            foreach (['metric_timeframe', 'timeframe'] as $key) {
                if ($metricTimeframe) $query[$key] = $metricTimeframe->value;
            }

            $this->fetchAllAndProcess(
                callback: $callback,
                endpoint: $instagramAccountId."/insights",
                query: $query,
            );
        }

        /**
         * Get daily insights (Reach, Views, etc.) for an Instagram account as Total Values.
         *
         * @see https://developers.facebook.com/docs/instagram-api/reference/ig-user/insights/
         *
         * @param string $instagramAccountId
         * @param string $since
         * @param string $timezone
         * @param int $option
         * @return array Insights data.
         * @throws GuzzleException
         */
        public function getDailyInstagramAccountTotalValueInsights(
            string $instagramAccountId,
            string $since,
            string $until,
            string $timezone = 'America/Caracas',
            int    $option = 1,
        ): array
        {
            $metrics = match ($option) {
                1 => [InstagramAccountMetric::REACH, InstagramAccountMetric::VIEWS],
                2 => [InstagramAccountMetric::FOLLOWS_AND_UNFOLLOWS],
                3 => [InstagramAccountMetric::COMMENTS, InstagramAccountMetric::LIKES, InstagramAccountMetric::SAVES, InstagramAccountMetric::SHARES, InstagramAccountMetric::TOTAL_INTERACTIONS],
                4 => [InstagramAccountMetric::PROFILE_LINK_TAPS],
                default => [InstagramAccountMetric::WEBSITE_CLICKS, InstagramAccountMetric::PROFILE_VIEWS, InstagramAccountMetric::ACCOUNTS_ENGAGED, InstagramAccountMetric::REPLIES, InstagramAccountMetric::CONTENT_VIEWS],
            };

            $metricBreakdown = match ($option) {
                1 => [MetricBreakdown::MEDIA_PRODUCT_TYPE, MetricBreakdown::FOLLOW_TYPE],
                2 => [MetricBreakdown::FOLLOW_TYPE],
                3 => [MetricBreakdown::MEDIA_PRODUCT_TYPE],
                4 => [MetricBreakdown::CONTACT_BUTTON_TYPE],
                default => [],
            };

            $insights = $this->getInstagramAccountInsights(
                instagramAccountId: $instagramAccountId,
                since: $since,
                until: $until,
                timezone: $timezone,
                metrics: $metrics,
                metricType: MetricType::TOTAL_VALUE,
                metricPeriod: MetricPeriod::DAY,
                metricBreakdown: $metricBreakdown,
            );

            $returnedMetrics = array_map(fn($m) => $m['name'] ?? '', $insights['data'] ?? []);
            foreach ($metrics as $metric) {
                $metricName = $metric instanceof \BackedEnum ? $metric->value : $metric;
                if (!in_array($metricName, $returnedMetrics)) {
                    $insights['data'][] = [
                        'name'        => $metricName,
                        'period'      => 'day',
                        'title'       => ucwords(str_replace('_', ' ', $metricName)),
                        'description' => '',
                        'id'          => "{$instagramAccountId}/insights/{$metricName}/day",
                        'total_value' => [
                            'value'      => 0,
                            'breakdowns' => []
                        ]
                    ];
                }
            }

            return $insights;
        }

        /**
         * Get lifetime metrics (mostly Demographics) for an Instagram account as Total Values.
         *
         * @see https://developers.facebook.com/docs/instagram-api/reference/ig-user/insights/
         * @note Lifetime metrics do not support specific time ranges but return current accumulated data.
         *
         * @param string $instagramAccountId
         * @param string $since
         * @param string $until
         * @param string $timezone
         * @param InstagramAccountMetric|InstagramAccountMetric[]|null $metrics
         * @param MetricGroup|null $metricGroup
         * @param MetricBreakdown|MetricBreakdown[]|null $metricBreakdown
         * @return array Insights data.
         * @throws GuzzleException
         * @throws Exception
         */
        public function getLifetimeInstagramAccountTotalValueInsights(
            string                            $instagramAccountId,
            string                            $since,
            string                            $until,
            string                            $timezone = 'America/Caracas',
            InstagramAccountMetric|array|null $metrics = null,
            ?MetricGroup                      $metricGroup = null,
            MetricBreakdown|array|null        $metricBreakdown = null,
        ): array
        {
            if (!$metricGroup && empty(array_intersect($metrics, [InstagramAccountMetric::FOLLOWER_DEMOGRAPHICS, InstagramAccountMetric::REACHED_AUDIENCE_DEMOGRAPHICS, InstagramAccountMetric::ENGAGED_AUDIENCE_DEMOGRAPHICS]))) {
                throw new Exception("Invalid metrics or metricGroup provided.");
            }

            return $this->getInstagramAccountInsights(
                instagramAccountId: $instagramAccountId,
                since: $since,
                until: $until,
                timezone: $timezone,
                metrics: $metrics,
                metricGroup: $metricGroup,
                metricType: MetricType::TOTAL_VALUE,
                metricPeriod: MetricPeriod::LIFETIME,
                metricBreakdown: $metricBreakdown,
            );
        }

        /**
         * Get daily Reach metrics for an Instagram account as a Time Series.
         *
         * @see https://developers.facebook.com/docs/instagram-api/reference/ig-user/insights/
         * @note Currently, only the 'reach' metric supports 'time_series'.
         *
         * @param string $instagramAccountId
         * @param string $since
         * @param string $timezone
         * @param MetricGroup|null $metricGroup
         * @return array Insights data.
         * @throws GuzzleException
         */
        public function getDailyInstagramAccountTimeSeriesInsights(
            string       $instagramAccountId,
            string       $since,
            string       $timezone = 'America/Caracas',
            ?MetricGroup $metricGroup = null,
        ): array
        {
            return $this->getInstagramAccountInsights(
                instagramAccountId: $instagramAccountId,
                since: $since,
                until: Carbon::parse($since)->addDay()->format('Y-m-d'),
                timezone: $timezone,
                metrics: $metricGroup ? null : InstagramAccountMetric::REACH,
                metricGroup: $metricGroup,
                metricType: MetricType::TIME_SERIES,
                metricPeriod: MetricPeriod::LIFETIME,
            );
        }

        /**
         * Check if the metric type is valid for the given element (metric or metric group).
         *
         * @param MetricType $metricType
         * @param Metric|MetricGroup|Metric[] $data
         * @return bool
         */
        protected function isValidMetricType(MetricType $metricType, \BackedEnum|MetricGroup|array $data): bool
        {
            $metrics = is_array($data) ? $data : (($data instanceof MetricGroup) ? $data->getMetrics() : [$data]);

            foreach ($metrics as $metric) {
                if ($metric instanceof \BackedEnum && method_exists($metric, 'allowedMetricTypes')) {
                    $allowed = $metric->allowedMetricTypes();
                    if (!in_array($metricType, $allowed)) {
                        return false;
                    }
                }
            }

            return true;
        }

        /**
         * Check if the insights' period is valid for the given element (metric or metric group).
         *
         * @param MetricPeriod $metricPeriod
         * @param Metric|MetricGroup|Metric[] $data
         * @return bool
         */
        protected function isValidMetricPeriod(MetricPeriod $metricPeriod, \BackedEnum|MetricGroup|array $data): bool
        {
            $metrics = is_array($data) ? $data : (($data instanceof MetricGroup) ? $data->getMetrics() : [$data]);

            foreach ($metrics as $metric) {
                if ($metric instanceof \BackedEnum && method_exists($metric, 'allowedPeriods')) {
                    $allowed = $metric->allowedPeriods();
                    if (!in_array($metricPeriod, $allowed)) {
                        return false;
                    }
                }
            }

            return true;
        }

        /**
         * Check if the insights' timeframe is valid for the given element (metric or metric group).
         *
         * @param MetricTimeframe $metricTimeframe
         * @param Metric|MetricGroup|Metric[] $data
         * @return bool
         */
        protected function isValidMetricTimeframe(MetricTimeframe $metricTimeframe, \BackedEnum|MetricGroup|array $data): bool
        {
            $metrics = is_array($data) ? $data : (($data instanceof MetricGroup) ? $data->getMetrics() : [$data]);

            foreach ($metrics as $metric) {
                if ($metric instanceof \BackedEnum && method_exists($metric, 'allowedTimeframes')) {
                    $allowed = $metric->allowedTimeframes();
                    if (!in_array($metricTimeframe, $allowed)) {
                        return false;
                    }
                }
            }

            return true;
        }

        /**
         * Check if the insights' breakdown is valid for the given element (metric or metric group).
         *
         * @param MetricBreakdown|array $metricBreakdown
         * @param Metric|MetricGroup|Metric[] $data
         * @return bool
         */
        /**
         * @param MetricSet $set
         * @param array $customMetrics
         * @param string $defaultFields
         * @return string
         */
        protected function resolveMetrics(MetricSet $set, array $customMetrics, string $defaultFields): string
        {
            if ($set === MetricSet::CUSTOM) {
                if (empty($customMetrics)) {
                    return $defaultFields;
                }

                return implode(',', array_unique(array_map(function ($m) {
                    return $m instanceof \BackedEnum ? $m->value : $m;
                }, $customMetrics)));
            }

            return $defaultFields;
        }

        /**
         * @param MetricBreakdown|string|array|null $metricBreakdown
         * @return string|null
         */
        protected function resolveBreakdowns(MetricBreakdown|string|array|null $metricBreakdown): ?string
        {
            if (!$metricBreakdown) {
                return null;
            }

            if (is_string($metricBreakdown)) {
                return $metricBreakdown;
            }

            if (is_array($metricBreakdown)) {
                return implode(',', array_map(function ($b) {
                    return $b instanceof MetricBreakdown ? $b->value : $b;
                }, $metricBreakdown));
            }

            return $metricBreakdown->value;
        }

        /**
         * Updates the query with the current pagination cursor and guards against infinite loops.
         *
         * @param array $query The request query array to update.
         * @param string|null $after The current 'after' cursor.
         * @param string|null $prevAfter The previous 'after' cursor.
         * @return bool False if an infinite loop is detected (current cursor same as previous), true otherwise.
         */
        protected function updatePaginationQuery(array &$query, ?string $after, ?string &$prevAfter): bool
        {
            if (!$after) {
                return true;
            }
            if ($after === $prevAfter) {
                return false;
            }
            $prevAfter = $after;
            $query['after'] = $after;

            return true;
        }

        protected function isValidMetricBreakdown(MetricBreakdown|string|array $metricBreakdown, \BackedEnum|MetricGroup|array $data): bool
        {
            if (is_string($metricBreakdown) || $metricBreakdown === []) {
                return true;
            }
            $provided = is_array($metricBreakdown) ? $metricBreakdown : [$metricBreakdown];
            if (empty($provided)) {
                return true;
            }
            $allowedCombinations = [];
            if ($data instanceof \BackedEnum) {
                $data = [$data];
            }
            foreach ($data as $item) {
                if ($item instanceof \BackedEnum) {
                    if (method_exists($item, 'allowedBreakdowns')) {
                        $allowedCombinations[] = $item->allowedBreakdowns();
                    }
                } else {
                    $metric = MarketingMetric::tryFrom(trim($item)) ?? Metric::tryFrom(trim($item));
                    if ($metric && method_exists($metric, 'allowedBreakdowns')) {
                        $allowedCombinations[] = $metric->allowedBreakdowns();
                    }
                }
            }

            foreach ($allowedCombinations as $allowedCombination) {
                foreach ($allowedCombination as $combo) {
                    $providedValues = array_map(fn($b) => $b instanceof MetricBreakdown ? $b->value : $b, $provided);
                    $comboValues = array_map(fn($b) => $b instanceof MetricBreakdown ? $b->value : $b, $combo);
                    if ((count($providedValues) === count($comboValues)) && (array_intersect($providedValues, $comboValues) === $providedValues)) {
                        return true;
                    }
                }
            }

            return false;
        }

        protected function formatAdAccountId(string $accountId): string
        {
            return str_starts_with($accountId, 'act_') ? $accountId : 'act_'.$accountId;
        }

        /**
         * @param string $pageId
         * @param int $limit
         * @param string|null $after
         * @param string|null $fields
         * @return array
         * @throws GuzzleException
         */
        public function getPageLeadgenForms(
            string $pageId,
            int $limit = 100,
            ?string $after = null,
            ?string $fields = null
        ): array {
            $query = [
                'limit' => $limit,
            ];
            if ($after !== null && $after !== '') {
                $query['after'] = $after;
            }
            if ($fields !== null && $fields !== '') {
                $query['fields'] = $fields;
            }

            $response = $this->performRequest(
                method: 'GET',
                endpoint: $pageId . '/leadgen_forms',
                query: $query,
                tokenSample: TokenSample::PAGE
            );

            return json_decode($response->getBody()->getContents(), true);
        }

        /**
         * @param string $formId
         * @param int $limit
         * @param string|null $after
         * @param string|null $fields
         * @param array|null $filtering
         * @return array
         * @throws GuzzleException
         */
        public function getFormLeads(
            string $formId,
            int $limit = 100,
            ?string $after = null,
            ?string $fields = null,
            ?array $filtering = null
        ): array {
            $query = [
                'limit' => $limit,
            ];
            if ($after !== null && $after !== '') {
                $query['after'] = $after;
            }
            if ($fields !== null && $fields !== '') {
                $query['fields'] = $fields;
            }
            if (!empty($filtering)) {
                $query['filtering'] = json_encode($filtering);
            }

            $response = $this->performRequest(
                method: 'GET',
                endpoint: $formId . '/leads',
                query: $query,
                tokenSample: TokenSample::PAGE
            );

            return json_decode($response->getBody()->getContents(), true);
        }
    }
