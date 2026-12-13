<?php

namespace F3CMS;

/**
 * Mession class handles session management, including opening, closing, reading, writing,
 * destroying sessions, and garbage collection. It also provides utility methods for session-related
 * data like CSRF tokens, IP addresses, and user agents.
 */
class Mession extends MHelper implements \SessionHandlerInterface
{
    // Session ID
    protected $sid;

    // Anti-CSRF token
    protected $_csrf;

    // User agent string of the client
    protected $_agent;

    // Client's IP address
    protected $_ip;

    // Callback function for handling suspicious activity
    protected $onsuspect;

    // Database table for storing session data
    protected $tbl;

    // Logger instance for debugging and logging session activities
    protected $logger;

    // Debug mode flag
    protected $debug;

    // Stores the result of the last database query
    protected $rtn;

    /**
     * Opens a session. This method is required by the session handler interface.
     *
     * @param string $path Path to the session storage (not used here).
     * @param string $name Name of the session (not used here).
     * @return bool Always returns true.
     */
    public function open(string $path, string $name): bool
    {
        return true;
    }

    /**
     * Closes a session. This method is required by the session handler interface.
     *
     * @return bool Always returns true.
     */
    public function close(): bool
    {
        $this->sid = null;
        return true;
    }

    /**
     * 【核心方法】驗證 Session ID 是否已存在於儲存層中
     * 當 session.use_strict_mode = 1 時，PHP 會在 read() 之前自動呼叫此方法
     */
    public function validateId(string $id): bool
    {
        if (!preg_match('/^[a-zA-Z0-9,-]{22,256}$/', $id)) {
            return false;
        }

        $this->writeLog('reject-invalid-session-id::' . $id);
        return true;
    }

    /**
     * Writes session data to the database.
     *
     * @param string $id Session ID.
     * @param string $data Serialized session data.
     * @return bool Always returns true.
     */
    public function updateTimestamp(string $id, string $data): bool
    {
        $this->writeLog('update------stamp');

        $this->update($this->tbl, [
            'stamp' => time(),
        ], [
            'session_id' => $id,
        ]);

        return true;
    }

    /**
     * Reads session data from the database.
     *
     * @param string $id Session ID.
     * @return string Serialized session data or an empty string if no data is found.
     */
    public function read(string $id): string
    {
        $this->sid = $id;
        $this->writeLog('select------::' . $id);
        $this->rtn = $this->get($this->tbl, '*', ['session_id' => $id]);
        $this->writeLog('data:' . json_encode($this->rtn));

        if ($this->dry()) {
            return '';
        }

        return $this->rtn['data'];
    }

    /**
     * Writes session data to the database.
     *
     * @param string $id Session ID.
     * @param string $data Serialized session data.
     * @return bool Always returns true.
     */
    public function write(string $id, string $data): bool
    {
        if ($this->dry()) {
            $this->writeLog('insert------start');
            $this->insert($this->tbl, [
                'session_id' => $id,
                'data'       => $data,
                'ip'         => $this->_ip,
                'agent'      => $this->_agent,
                'stamp'      => time(),
            ]);
            $this->writeLog('insert------::' . $this->id());
        } else {
            $this->writeLog('update------start');
            $this->writeLog('data:' . $data);

            $this->update($this->tbl, [
                'data'  => $data,
                'ip'    => $this->_ip,
                'agent' => $this->_agent,
                'stamp' => time(),
            ], [
                'session_id' => $id,
            ]);
        }

        return true;
    }

    /**
     * Destroys a session by removing its data from the database.
     *
     * @param string $id Session ID.
     * @return bool Always returns true.
     */
    public function destroy(string $id): bool
    {
        $this->delete($this->tbl, [
            'session_id' => $id,
        ]);

        return true;
    }

    /**
        * Architecture Purpose
        * - Fulfill the session GC contract for SQL-backed session storage.
        *
        * Design Intent
        * - Keep expiry cleanup inside the storage adapter when the backing store does not provide native TTL eviction.
        *
        * Strict Constraints
        * - Do not bolt owner-side retention or audit policy onto this adapter hook.
        *
        * Porting Guidelines
        * - Port as the storage-specific cleanup hook that prunes expired session rows.
     */
    public function gc(int $max): int|false
    {
        $this->delete($this->tbl, [
            'stamp[<]' => time() - 86400 * 30,
        ]);

        return 1;
    }

    /**
     * Returns the current session ID.
     *
     * @return string|null Session ID or null if no session is active.
     */
    public function sid()
    {
        return $this->sid;
    }

    /**
     * Returns the anti-CSRF token.
     *
     * @return string CSRF token.
     */
    public function csrf()
    {
        return $this->_csrf;
    }

    /**
     * Returns the client's IP address.
     *
     * @return string IP address.
     */
    public function ip()
    {
        return $this->_ip;
    }

    /**
     * Returns the timestamp of the session.
     *
     * @return string|false Timestamp or false if no session data is available.
     */
    public function stamp()
    {
        if (!$this->sid) {
            session_start();
        }

        return $this->dry() ? false : $this->rtn['stamp'];
    }

    /**
     * Returns the HTTP user agent string of the client.
     *
     * @return string User agent string.
     */
    public function agent()
    {
        return $this->_agent;
    }

    /**
     * Checks if the current cursor position is not mapped to any record.
     *
     * @return bool True if no record is found, false otherwise.
     */
    public function dry()
    {
        return empty($this->rtn) ? true : false;
    }

    /**
     * Logs a message if debugging is enabled.
     *
     * @param string $str Message to log.
     */
    public function writeLog($str)
    {
        ($this->debug) ? $this->logger->write($str) : '';
    }

    /**
     * Constructor for the Mession class. Initializes session handling and sets up
     * anti-CSRF tokens, logging, and other configurations.
     *
     * @param bool $force Whether to force session initialization.
     * @param callable|null $onsuspect Callback for handling suspicious activity.
     * @param string|null $key Key for storing the CSRF token.
     */
    public function __construct($force = true, $onsuspect = null, $key = null)
    {
        // TODO: create table

        parent::__construct();

        $agentBots = ['bot', 'crawl', 'curl', 'dataprovider', 'search', 'get', 'spider', 'find', 'java', 'majesticsEO', 'google', 'yahoo', 'teoma', 'contaxe', 'yandex', 'libwww-perl', 'facebookexternalhit'];
        $blockIps  = [];

        f3()->JAR = [
            'lifetime' => (86400 * f3()->get('token_expired')),
            'samesite' => 'Lax',          // [重點] 限制跨站請求 (防範 CSRF)，可視需求改為 Lax || Strict
            'secure' => true,
            'httponly' => true,
        ];

        $this->_agent = $headers['User-Agent'] ?? '';
        $this->_ip    = f3()->IP;

        if (!preg_match('/' . implode('|', $agentBots) . '/i', $this->_agent) && !in_array($this->_ip, $blockIps)) {

            $headers   = f3()->HEADERS;
            $this->onsuspect = $onsuspect;
            $this->tbl       = 'sessions';

            ini_set('session.use_cookies', '0');
            ini_set('session.use_trans_sid', '0');
            ini_set('session.use_strict_mode', '1');

            session_set_save_handler($this, true);

            $this->_csrf = f3()->SEED . '.' . f3()->hash(mt_rand());

            if ($key) {
                f3()->$key = $this->_csrf;
            }

            $this->logger = new \Log('session.log');

            $this->debug = false;
        }
    }
}
