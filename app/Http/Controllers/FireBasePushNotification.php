<?php

namespace App\Http\Controllers;

use App\Models\Superagent;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Google\Auth\HttpHandler\HttpHandlerFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class FireBasePushNotification extends Controller
{
    private string $url;
    private string $scope = 'https://www.googleapis.com/auth/firebase.messaging';
    private ?array $token = null;

    public function __construct()
    {
        $projectId = $this->resolveProjectId();
        $this->url = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";
    }

    private function resolveProjectId(): string
    {
        $configured = trim((string) config('services.firebase.project_id', ''));
        $fromFile = '';

        try {
            $credentials = $this->loadServiceAccountCredentials();
            $fromFile = trim((string) ($credentials['project_id'] ?? ''));
        } catch (\Throwable $e) {
            Log::warning('Firebase credentials unavailable while resolving project_id', [
                'error' => $e->getMessage(),
            ]);
        }

        // Credentials file is source of truth when env points at a different/legacy project.
        if ($fromFile !== '' && $configured !== '' && $configured !== $fromFile) {
            Log::warning('FIREBASE_PROJECT_ID mismatches firebase.json; using credentials project_id', [
                'env_project_id' => $configured,
                'credentials_project_id' => $fromFile,
            ]);

            return $fromFile;
        }

        if ($configured !== '') {
            return $configured;
        }

        if ($fromFile !== '') {
            return $fromFile;
        }

        return 'leaderfortrans-779a4';
    }

    private function getAccessToken(): string
    {
        if ($this->token !== null) {
            return $this->token['access_token'];
        }

        $credentials = $this->loadServiceAccountCredentials();
        $auth = new ServiceAccountCredentials($this->scope, $credentials);

        try {
            $this->token = $auth->fetchAuthToken(HttpHandlerFactory::build());
        } catch (\Throwable $e) {
            Log::error('Firebase auth failed', [
                'message' => $e->getMessage(),
                'credentials_path' => config('services.firebase.credentials'),
                'client_email' => $credentials['client_email'] ?? null,
            ]);

            throw new RuntimeException(
                'Firebase authentication failed. Verify storage/app/firebase.json on the server (valid service account key, unmodified private_key).',
                0,
                $e
            );
        }

        if (empty($this->token['access_token'])) {
            throw new RuntimeException('Firebase authentication returned no access token.');
        }

        return $this->token['access_token'];
    }

    /**
     * @return array<string, mixed>
     */
    private function loadServiceAccountCredentials(): array
    {
        $path = config('services.firebase.credentials', storage_path('app/firebase.json'));

        if (! is_readable($path)) {
            throw new RuntimeException("Firebase credentials file not found or not readable: {$path}");
        }

        $json = json_decode((string) file_get_contents($path), true);

        if (! is_array($json)) {
            throw new RuntimeException("Firebase credentials file is not valid JSON: {$path}");
        }

        if (! empty($json['private_key'])) {
            // cPanel/FTP uploads often store literal "\n" instead of real newlines.
            $json['private_key'] = str_replace('\\n', "\n", $json['private_key']);
        }

        return $json;
    }

    public function to($device, $body, $title = 'My favorite App', $extraData = [])
    {
        $type = $extraData['type']
            ?? $extraData['type_action']
            ?? $extraData['action_type']
            ?? null;

        $typeAction = $extraData['type_action']
            ?? $extraData['action_type']
            ?? $type;

        if ($type !== null) {
            $extraData['type'] = $type;
        }

        if ($typeAction !== null) {
            $extraData['type_action'] = $typeAction;
        }

        $data = [
            'token' => $device,
            'title' => $title,
            'body' => $body,
            'data' => $extraData,
        ];

        return $this->send($data);
    }

    public function send($data)
    {
        $headers = [
            'Authorization: Bearer ' . $this->getAccessToken(),
            'Content-Type: application/json',
        ];

        $fields = [
            'message' => [
                'token' => $data['token'],
                'notification' => [
                    'title' => $data['title'],
                    'body' => $data['body'],
                ],
            ],
        ];

        if (! empty($data['data']) && is_array($data['data'])) {
            // FCM data values MUST be strings. Nested arrays (e.g. booking_container_ids)
            // previously blew up with "Array to string conversion" on every stage notification.
            $fields['message']['data'] = $this->stringifyFcmData($data['data']);
        }

        $fields = json_encode($fields);
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $this->url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $fields);

        $result = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($result === false || $result === '') {
            Log::error('Firebase FCM HTTP request failed', [
                'curl_error' => $curlError,
                'http_code' => $httpCode,
                'url' => $this->url,
            ]);

            return json_encode([
                'error' => [
                    'status' => 'UNAVAILABLE',
                    'message' => $curlError !== '' ? $curlError : 'Empty FCM response',
                ],
            ]);
        }

        return $result;
    }

    /**
     * Flatten notification data to string values required by FCM HTTP v1.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private function stringifyFcmData(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            $key = (string) $key;
            if ($value === null) {
                $out[$key] = '';
            } elseif (is_bool($value)) {
                $out[$key] = $value ? '1' : '0';
            } elseif (is_scalar($value)) {
                $out[$key] = (string) $value;
            } else {
                $out[$key] = (string) json_encode($value, JSON_UNESCAPED_UNICODE);
            }
        }

        return $out;
    }

    public function index()
    {
        $input = [
            'method' => 'POST',
            'action' => route('fcm.send'),
        ];

        return view('admin.fcm.index', $input);
    }

    public function sendNotification(Request $request)
    {
        $request->validate([
            'title' => 'required|string',
            'body' => 'required|string',
        ]);

        try {
            $superAdminTokens = Superagent::whereNotNull('device_token')->get();
            foreach ($superAdminTokens as $token) {
                $result = $this->to($token->device_token, $request->body, $request->title);
                $response = json_decode($result, true);

                if (isset($response['name'])) {
                    continue;
                }
            }
            return redirect()->back()->with('success', __('alerts.success') . ' - ' . __('Notification sent successfully'));

            return redirect()->back()->with('error', __('Notification failed: ') . ($response['error']['message'] ?? 'Unknown error'));
        } catch (\Exception $e) {
            return redirect()->back()->with('error', __('Notification failed: ') . $e->getMessage());
        }
    }
}
