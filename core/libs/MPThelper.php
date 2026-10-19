<?php
/**
 * Class MPThelper is an abstraction of communication with the MediaPartner API.
 *
 * Usage: $api = new MPThelper();
 * Methods:
 *     call ($command, $request_data)
 */

namespace F3CMS;

/**
 * MPThelper
 */
class MPThelper
{
    /**
     * @var string
     */
    private $_api_merchant = '';
    /**
     * @var string
     */
    private $_api_secret = '';
    /**
     * @var string
     */
    private $_gateway_uri = 'https://qa.mediapartner.tw';
    /**
     * @var array
     */
    private $_commands = [
        'ping' => [
            'action'    => 'webhook/v1/ping',
            'hash_keys' => ['merchant'],
        ],
        'answer' => [
            'action'    => 'webhook/v1/answer',
            'hash_keys' => ['merchant'],
        ],
        'sendmail' => [
            'action'    => 'webhook/v1/sendmail',
            'hash_keys' => ['merchant'],
        ],
        'ask' => [
            'action'    => 'webhook/v1/ask',
            'hash_keys' => ['merchant'],
        ],
        'transcoder' => [
            'action'    => 'api/video/transcoder',
            'hash_keys' => ['filename', 'merchant'],
        ],
        'datakey' => [
            'action'    => 'api/video/key',
            'hash_keys' => ['slug', 'merchant'],
        ],
        'm3u8' => [
            'action'    => 'api/video/m3u8',
            'hash_keys' => ['slug', 'merchant'],
        ],
    ];

    /**
     * __construct
     *
     * @param string $api_merchant video name
     * @param string $api_secret   API secret
     *
     * @return void
     */
    public function __construct($api_merchant = null, $api_secret = null)
    {
        if (!empty($api_merchant)) {
            $this->_api_merchant = $api_merchant;
        }
        if (!empty($api_secret)) {
            $this->_api_secret = $api_secret;
        }

        if ('production' == f3()->get('APP_ENV')) {
            $this->_gateway_uri = 'https://dev.mediapartner.tw';
        }
    }

    /**
     * call - Send request to Mobile Payment API.
     *
     * @param string $command      request type
     * @param array  $request_data request data array
     *
     * @return array
     */
    public function call($command, $request_data)
    {
        if (!isset($this->_commands[$command])) {
            return false;
        }

        [$uri, $data] = $this->getURL($command, $request_data, 'array');

        // Send the HTTP request.
        return $this->_sendRequest($command, $uri, $data);
    }

    /**
     * getURL - Return API URL
     *
     * @param string $command      request type
     * @param array  $request_data request data array
     * @param string $return       array or string
     *
     * @return mixed
     */
    public function getURL($command, $request_data, $return = 'string')
    {
        if (!isset($this->_commands[$command])) {
            return false;
        }

        $action = 'video/path';

        // Append the action.
        if (isset($this->_commands[$command]['action'])) {
            $action = $this->_commands[$command]['action'];
        }

        // Append the uri.
        if (isset($this->_commands[$command]['uri'])) {
            $uri = $this->_commands[$command]['uri'];
        } else {
            $uri = sprintf('%s/%s', $this->_gateway_uri, $action);
        }

        $data = $this->_serialize($command, $request_data);

        // Obtain API URL
        return ('string' == $return) ? sprintf('%s?%s', $uri, $data) : [$uri, $data];
    }

    /**
     * _sendRequest - Make API request.
     *
     * @param string $command
     * @param string $uri          API URI
     * @param string $request_data request data in serialized form
     *
     * @return array|string|false
     */
    private function _sendRequest($command, $uri, $request_data)
    {
        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL            => $uri,
            CURLOPT_REFERER        => $uri,
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 120,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_14_5) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/79.0.3945.130 Safari/537.36 MPThelper/0.8',
            CURLOPT_POSTFIELDS     => $request_data,
        ]);

        self::_log([
            'event'          => 'request',
            'command'        => $command,
            'endpoint'       => parse_url($uri, PHP_URL_PATH),
            'merchant_hash'  => self::_fingerprint($this->_api_merchant),
            'payload_bytes'  => strlen($request_data),
        ]);

        $response = curl_exec($ch);
        if (false === $response) {
            $error = curl_error($ch);
            $errno = curl_errno($ch);
            curl_close($ch);

            self::_log([
                'event'   => 'transport_error',
                'command' => $command,
                'errno'   => $errno,
                'message' => $error,
            ]);

            return $this->_error(sprintf('cURL: %s', $error));
        }

        curl_close($ch);

        if (empty($response)) {
            self::_log([
                'event'   => 'empty_response',
                'command' => $command,
            ]);

            return false;
        }

        $rtn = jsonDecode($response);
        self::_logResponse($command, $response, $rtn);

        return empty($rtn) ? $response : $rtn;
    }

    /**
     * _serialize - Serialize data.
     *
     * @param string $command      request type
     * @param array  $request_data request data array
     *
     * @return string
     */
    private function _serialize($command = 'ping', $request_data = [])
    {
        if (!isset($this->_commands[$command])) {
            return false;
        }

        $hash_data = '';
        $hash_keys = $this->_commands[$command]['hash_keys'];

        $request_data['merchant'] = $this->_api_merchant;

        // Create the string to be hashed.
        foreach ($hash_keys as $k) {
            $hash_data .= ($request_data[$k] ?? '') . '-';
        }

        // Create hash key.
        $request_data['secret'] = hash_hmac('sha256', $hash_data . round(time() / 300), $this->_api_secret);

        // Serialize data.
        return http_build_query($request_data, '', '&');
    }

    /**
     * _error - Composite error message.
     *
     * @param string $message error message
     *
     * @return string
     */
    private function _error($message)
    {
        return sprintf('[MediaPartner] %s', $message);
    }

    private static function _logResponse($command, $response, $result)
    {
        $data = [
            'event'          => 'response',
            'command'        => $command,
            'response_type'  => gettype($result),
            'response_bytes' => strlen($response),
        ];

        if (is_array($result) && isset($result['code'])) {
            $data['code'] = $result['code'];
        }

        self::_log($data);
    }

    private static function _fingerprint($value)
    {
        return substr(hash('sha256', (string) $value), 0, 12);
    }

    /**
     * @param string|array $str
     */
    private static function _log($str)
    {
        $logger = new \Log('mediapartner.log');
        $logger->write((is_string($str)) ? $str : jsonEncode($str));
    }
}
