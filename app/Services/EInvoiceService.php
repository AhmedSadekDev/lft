<?php
namespace App\Services;

use App\Traits\ResponseTrait;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;

class EInvoiceService
{
    use ResponseTrait;

    protected $client;
    protected $baseUri;

    public function __construct()
    {
        $this->client  = new Client();
        $this->baseUri = env('API_BASE_URL');
    }

    /**
     * Get Access Token
     */
    public function getAccessToken($clientId = null, $clientSecret = null)
    {
        $clientId = $clientId ?? env('ETA_CLIENT_ID');
        $clientSecret = $clientSecret ?? env('ETA_CLIENT_SECRET');

        try {
            $response = $this->client->post("https://id.eta.gov.eg/connect/token", [
                'form_params' => [
                    'grant_type'    => 'client_credentials',
                    'client_id'     => $clientId,
                    'client_secret' => $clientSecret,
                    'scope'         => 'InvoicingAPI',
                ],
            ]);

            $data = json_decode($response->getBody(), true);

            return $data['access_token'] ?? null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Submit Invoice (V1.0)
     */
    public function submitInvoice($invoiceData, $accessToken)
    {
        try {
            // Prefer a pre-serialized document JSON from the desktop signer so ETA
            // sees the exact number literals that were hashed for CAdES.
            if (is_string($invoiceData) && $invoiceData !== '') {
                $trimmed = trim($invoiceData);
                if ($trimmed === '' || $trimmed[0] !== '{') {
                    return [
                        'status'  => false,
                        'message' => 'صيغة مستند الفاتورة الموقّعة غير صالحة',
                    ];
                }
                $payload = '{"documents":[' . $trimmed . ']}';
            } else {
                $previousPrecision = ini_get('serialize_precision');
                ini_set('serialize_precision', '-1');
                $payload = json_encode(
                    ['documents' => [$invoiceData]],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                );
                if ($previousPrecision !== false) {
                    ini_set('serialize_precision', $previousPrecision);
                }
            }

            $response = $this->client->post("{$this->baseUri}/api/v1.0/documentsubmissions", [
                'headers' => [
                    'Authorization' => 'Bearer ' . $accessToken,
                    'Content-Type'  => 'application/json',
                ],
                'body' => $payload,
            ]);

            return [
                'status'  => true,
                'data'    => json_decode($response->getBody(), true),
                'message' => 'Invoice submitted successfully',
            ];

        } catch (ClientException $e) {
            $responseBody = $e->hasResponse() ? json_decode($e->getResponse()->getBody()->getContents(), true) : [];

            if (isset($responseBody['error']) && (str_contains($responseBody['error'], 'identical to a previous payload') || str_contains($responseBody['error'], 'Try to submit payload after'))) {

                preg_match('/Try to submit payload after (\d+) se/', $responseBody['error'], $matches);

                if (! empty($matches[1])) {
                    $seconds          = (int) $matches[1];
                    $minutes          = floor($seconds / 60);
                    $remainingSeconds = $seconds % 60;

                    $formattedTime = $minutes > 0
                    ? "{$minutes} دقيقة و {$remainingSeconds} ثانية"
                    : "{$remainingSeconds} ثانية";
                } else {
                    $formattedTime = "بعض الوقت";
                }

                return [
                    'status'  => false,
                    'message' => "تم إرسال نفس بيانات الفاتورة مؤخرًا، يرجى الانتظار {$formattedTime} قبل إعادة الإرسال.",
                ];
            }

            return [
                'status'  => false,
                'message' => 'ETA API Error: ' . json_encode($responseBody),
            ];
        } catch (GuzzleException $e) {
            return [
                'status'  => false,
                'message' => 'ETA Connection Error: ' . $e->getMessage(),
            ];
        } catch (\Throwable $e) {
            return [
                'status'  => false,
                'message' => 'Unexpected Error: ' . $e->getMessage(),
            ];
        }

    }
    /**
     * Submit Invoice (V1.0)
     */
    public function getDocumentShareToken(string $documentUuid, string $accessToken)
    {
        try {
            $response = $this->client->get("{$this->baseUri}/api/v1/documents/$documentUuid/raw", [
                'headers' => [
                    'Authorization' => 'Bearer ' . $accessToken,
                    'Content-Type'  => 'application/json',
                ]
            ]);
    
            $responseBody = json_decode($response->getBody(), true);
            return [
                'status'  => true,
                'data'    => [
                    'share_url' => $responseBody['shareUrl'] ?? null,
                    'token'     => $this->extractTokenFromUrl($responseBody['shareUrl'] ?? ''),
                ],
                'message' => 'Share token retrieved successfully',
            ];
        } catch (\Exception $e) {
            return [
                'status'  => false,
                'message' => 'Failed to retrieve share token: ' . $e->getMessage(),
            ];
        }
    }


    /**
     * Cancel or Reject Invoice (V1.0)
     */
    public function updateInvoiceState($invoice_uuid, $status, $reason, $accessToken)
    {
        try {
            $response = $this->client->put("{$this->baseUri}/api/v1.0/documents/state/$invoice_uuid/state", [
                'headers' => [
                    'Authorization' => "Bearer {$accessToken}",
                    'Content-Type'  => 'application/json',
                ],
                'body'    => json_encode( [
                    'status' => $status,
                    'reason' => $reason,
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            ]);

            return json_decode($response->getBody(), true);
        } catch (GuzzleException $e) {
            
            $res = $e->hasResponse() ?   json_decode($e->getResponse()->getBody()->getContents(), true)  : [];
            
            return [
                'status'  => false,
                'message' =>$e->hasResponse() ? 'تم تغيير الحالة بواسطة المستقبل او الطرف الثالت' :  $e->getMessage(),
                'orgRes' =>  $res
            ];
        }
    }

    /**
     * Get Invoice (V1.0)
     */
    public function getInvoice($invoice_uuid, $accessToken)
    {
        try {
            $response = $this->client->get("{$this->baseUri}/api/v1.0/documents/{$invoice_uuid}/raw", [
                'headers' => [
                    'Authorization' => "Bearer {$accessToken}",
                    'Content-Type'  => 'application/json',
                ],
            ]);

            return json_decode($response->getBody(), true);
        } catch (GuzzleException $e) {
            return [
                'status'  => false,
                'message' => $e->getMessage(),
            ];
        }
    }
    
    public function getInvoicePDF($invoice_uuid, $accessToken)
    {
        try {
            $response = $this->client->get("{$this->baseUri}/api/v1.0/documents/{$invoice_uuid}/pdf", [
                'headers' => [
                    'Authorization' => "Bearer {$accessToken}",
                    'Content-Type'  => 'application/json',
                    'Accept-Language' => 'ar'
                ],
            ]);
            return (string)  $response->getBody() ;
        } catch (GuzzleException $e) {
            return null;
        }
    }
    
    /**
     * Get invoice details (Document Details)
     */
    // داخل class EInvoiceService

    public function getInvoiceDetails($uuid, $accessToken)
    {
        try {
            $response = $this->client->get("{$this->baseUri}/api/v1.0/documents/{$uuid}/details", [
                'headers' => [
                    'Authorization' => "Bearer {$accessToken}",
                    'Content-Type'  => 'application/json',
                ],
            ]);

            $result = json_decode($response->getBody(), true);

            return [
                'status' => true,
                'data'   => $result,
            ];

        } catch (GuzzleException $e) {
            return [
                'status'  => false,
                'message' => $e->getResponse()
                ? $e->getResponse()->getBody()->getContents()
                : $e->getMessage(),
            ];
        }
    }

    /**
     * Search taxpayers on ETA (best-effort; endpoint availability varies by environment).
     */
    public function searchTaxpayer(string $query, string $accessToken, int $pageSize = 20)
    {
        $query = trim($query);
        if ($query === '') {
            return [
                'status' => false,
                'message' => 'أدخل رقمًا ضريبيًا أو اسمًا للبحث',
            ];
        }

        $endpoints = [
            "{$this->baseUri}/api/v1.0/codetypes/taxpayer/search?TaxCodeOrName={$query}&PgSize={$pageSize}&PgNo=1",
            "{$this->baseUri}/api/v1/codetypes/taxpayer/search?TaxCodeOrName=".urlencode($query)."&PgSize={$pageSize}&PgNo=1",
        ];

        $lastError = null;
        foreach ($endpoints as $url) {
            try {
                $response = $this->client->get($url, [
                    'headers' => [
                        'Authorization' => 'Bearer '.$accessToken,
                        'Content-Type' => 'application/json',
                        'Accept' => 'application/json',
                    ],
                ]);

                return [
                    'status' => true,
                    'data' => json_decode($response->getBody(), true),
                ];
            } catch (GuzzleException $e) {
                $lastError = $e->hasResponse()
                    ? $e->getResponse()->getBody()->getContents()
                    : $e->getMessage();
            }
        }

        return [
            'status' => false,
            'message' => 'بحث الممول غير متاح حاليًا: '.($lastError ?: 'unknown'),
        ];
    }

    protected function extractTokenFromUrl(string $url): ?string
    {
        if ($url === '') {
            return null;
        }

        $parts = parse_url($url);
        if (! empty($parts['query'])) {
            parse_str($parts['query'], $query);
            if (! empty($query['token'])) {
                return $query['token'];
            }
            if (! empty($query['shareToken'])) {
                return $query['shareToken'];
            }
        }

        return null;
    }

}
