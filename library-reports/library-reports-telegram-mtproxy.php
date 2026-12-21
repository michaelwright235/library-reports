<?php

use Amp\TimeoutCancellation;
use danog\MadelineProto\API;
use danog\MadelineProto\LocalFile;
use danog\MadelineProto\Logger;
use danog\MadelineProto\ParseMode;
use danog\MadelineProto\PeerNotInDbException;
use danog\MadelineProto\RPCErrorException;
use danog\MadelineProto\RichParseMode;
use danog\MadelineProto\Settings;
use danog\MadelineProto\Stream\MTProtoTransport\ObfuscatedStream;

class LibraryReportsTelegramMtProxy
{
    private function __construct(private API $client)
    {
    }

    public static function parse_link(#[\SensitiveParameter] string $link): ?array
    {
        $url = wp_parse_url($link);
        $scheme = strtolower($url['scheme'] ?? '');
        $host = strtolower($url['host'] ?? '');
        $path = rtrim($url['path'] ?? '', '/');
        if (!(($scheme === 'tg' && $host === 'proxy' && $path === '')
            || ($scheme === 'https' && $host === 't.me' && $path === '/proxy'))
            || isset($url['user']) || isset($url['port']) || isset($url['fragment'])) {
            return null;
        }

        // Preserve the plus sign in base64 proxy secrets.
        parse_str(str_replace('+', '%2B', $url['query'] ?? ''), $parameters);
        $server = $parameters['server'] ?? '';
        $port = $parameters['port'] ?? '';
        $secret = $parameters['secret'] ?? '';
        if (!is_string($server) || !is_string($port) || !is_string($secret)) {
            return null;
        }
        $server = trim($server, '[]');
        if ((!filter_var($server, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            && !filter_var($server, FILTER_VALIDATE_IP))
            || !preg_match('/\A[0-9]{1,5}\z/', $port) || (int) $port < 1 || (int) $port > 65535
            || !preg_match('~\A[A-Za-z0-9_+/-]{22,1024}={0,2}\z~', $secret)) {
            return null;
        }

        return ['address' => $server, 'port' => (int) $port, 'secret' => $secret];
    }

    public static function connect(
        #[\SensitiveParameter] string $token,
        #[\SensitiveParameter] array $proxy,
        ?string $api_id = null,
        #[\SensitiveParameter] ?string $api_hash = null
    ) {
        $api_id = (int) ($api_id ?? get_option(LibraryReportsSettings::SETTINGS_OPT_TELEGRAM_API_ID, ''));
        $api_hash ??= get_option(LibraryReportsSettings::SETTINGS_OPT_TELEGRAM_API_HASH, '');
        if (!$api_id || $api_hash === '') {
            return new WP_Error('telegram_mtproxy_credentials_missing', 'Для MTProxy укажите api_id и api_hash приложения Telegram в настройках.');
        }

        $autoload = __DIR__ . '/vendor/mtproxy/autoload.php';
        if (PHP_VERSION_ID < 80204 || PHP_INT_SIZE < 8 || !is_file($autoload)) {
            return new WP_Error('telegram_mtproxy_dependency_missing', 'Для MTProxy установите зависимости плагина через Composer и используйте 64-разрядный PHP 8.2.4 или новее.');
        }

        $directory = self::session_directory($token, $api_id, $api_hash, $proxy);
        if ($directory === null) {
            return new WP_Error('telegram_mtproxy_session_unavailable', 'Не удалось создать закрытый каталог сессии MTProxy вне каталога сайта. Проверьте LIBRARY_REPORTS_TELEGRAM_SESSION_DIR.');
        }

        $php_error_log = ini_get('error_log');
        try {
            require_once $autoload;
            try {
                ObfuscatedStream::decodeSecret($proxy['secret']);
            } catch (\danog\MadelineProto\Exception $error) {
                return new WP_Error('telegram_mtproxy_secret_invalid', 'Проверьте параметр secret в ссылке MTProxy.');
            }
            $settings = new Settings();
            ini_set('error_log', $directory . '/php-error.log');
            $settings->getAppInfo()->setApiId($api_id)->setApiHash($api_hash)->setShowPrompt(false);
            $settings->getConnection()->setTimeout(8)->setUseDoH(false)->addProxy(ObfuscatedStream::class, $proxy);
            $settings->getRpc()->setFloodTimeout(0)->setRpcDropTimeout(20);
            $settings->getLogger()->setType(Logger::FILE_LOGGER)->setExtra($directory . '/madeline.log')->setLevel(Logger::ERROR);

            $client = new API($directory . '/bot.madeline', $settings);
            $client->botLogin($token);
            return new self($client);
        } catch (RPCErrorException $error) {
            return match ($error->rpc) {
                'ACCESS_TOKEN_INVALID', 'ACCESS_TOKEN_EXPIRED' => new WP_Error('telegram_invalid_token', 'Telegram отклонил токен бота. Проверьте его в настройках.'),
                'API_ID_INVALID', 'API_ID_PUBLISHED_FLOOD' => new WP_Error('telegram_mtproxy_api_invalid', 'Telegram отклонил данные приложения. Проверьте api_id и api_hash.'),
                default => self::connection_failed()
            };
        } catch (Throwable $error) {
            return self::connection_failed();
        } finally {
            if ($php_error_log !== false && ini_get('error_log') !== $php_error_log) {
                ini_set('error_log', $php_error_log);
            }
        }
    }

    private static function connection_failed(): WP_Error
    {
        return new WP_Error('telegram_mtproxy_connection_failed', 'Не удалось подключить бота через MTProxy. Проверьте ссылку, токен, api_id и api_hash.');
    }

    private static function session_directory(
        #[\SensitiveParameter] string $token,
        int $api_id,
        #[\SensitiveParameter] string $api_hash,
        #[\SensitiveParameter] array $proxy
    ): ?string {
        $storage = defined('LIBRARY_REPORTS_TELEGRAM_SESSION_DIR') ? LIBRARY_REPORTS_TELEGRAM_SESSION_DIR : sys_get_temp_dir();
        $base = realpath($storage);
        if ($base === false || !is_dir($base) || !is_writable($base)) {
            return null;
        }
        foreach ([ABSPATH, $_SERVER['DOCUMENT_ROOT'] ?? ABSPATH] as $web_root) {
            $web_root = $web_root !== '' ? realpath($web_root) : false;
            if ($web_root !== false && str_starts_with($base . '/', rtrim($web_root, '/') . '/')) {
                return null;
            }
        }

        // The proxy is part of the session identifier so changes take effect on the next send.
        $identity = wp_json_encode([ABSPATH, get_current_blog_id(), $token, $api_id, $api_hash, $proxy]);
        $directory = $base . '/lr-telegram-' . substr(hash_hmac('sha256', $identity, wp_salt('auth')), 0, 32);
        if (is_link($directory) || (!is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory))) {
            return null;
        }
        $permissions = fileperms($directory);
        if ($permissions === false || ($permissions & 0077) !== 0 || !is_writable($directory)) {
            return null;
        }
        return $directory;
    }

    public function check_channel(string $channel)
    {
        try {
            $bot = $this->client->fullGetSelf();
            if (empty($bot['bot'])) {
                return self::connection_failed();
            }
            if ($this->client->getType($channel) !== API::PEER_TYPE_CHANNEL) {
                return new WP_Error('telegram_not_a_channel', 'Укажите ID или @username канала Telegram.');
            }

            $result = $this->client->channels->getParticipant(
                channel: $channel,
                participant: ['_' => 'inputPeerSelf'],
                cancellation: new TimeoutCancellation(15)
            );
            $participant = $result['participant'] ?? [];
            $status = $participant['_'] ?? '';
            if ($status === 'channelParticipantCreator'
                || ($status === 'channelParticipantAdmin' && ($participant['admin_rights']['post_messages'] ?? false) === true)) {
                return true;
            }
            return new WP_Error('telegram_channel_permission_missing', 'У бота нет права публиковать сообщения в этом канале. Проверьте права администратора.');
        } catch (PeerNotInDbException $error) {
            return self::unknown_channel();
        } catch (RPCErrorException $error) {
            if (in_array($error->rpc, ['CHANNEL_PRIVATE', 'CHANNEL_INVALID', 'CHAT_ADMIN_REQUIRED', 'USER_NOT_PARTICIPANT', 'USERNAME_NOT_OCCUPIED', 'USERNAME_INVALID'], true)) {
                return new WP_Error('telegram_channel_unavailable', 'Проверьте ID канала Telegram и право бота публиковать посты в канале.');
            }
            return self::connection_failed();
        } catch (Throwable $error) {
            return self::connection_failed();
        }
    }

    private static function unknown_channel(): WP_Error
    {
        return new WP_Error('telegram_mtproxy_channel_unknown', 'Сессия MTProxy ещё не знает этот канал. Для публичного канала укажите @username. Для закрытого канала опубликуйте в нём сообщение после запуска сессии и проверьте права бота.');
    }

    public function send(string $method, array $payload)
    {
        $peer = $payload['chat_id'];
        $files = [];
        $timeout = 30;
        $deadline = microtime(true) + $timeout;
        $cancellation = new TimeoutCancellation($timeout);
        try {
            if ($method === 'sendMessage') {
                $this->client->messages->sendMessage(
                    peer: $peer,
                    message: $payload['text'],
                    no_webpage: true,
                    parse_mode: ParseMode::HTML,
                    cancellation: $cancellation
                );
            } elseif ($method === 'sendRichMessage') {
                if (!method_exists($this->client, 'sendRichMessage')) {
                    return new WP_Error('telegram_mtproxy_rich_message_unavailable', 'Для отправки длинного текста вместе с фотографиями обновите зависимости плагина Telegram.');
                }
                $message = $payload['rich_message'];
                $bindings = [];
                foreach ($message['media'] as $binding) {
                    $bindings[$binding['id']] = self::download_photo($binding['media']['media'], $deadline, $files);
                }
                $this->client->sendRichMessage(
                    peer: $peer,
                    message: $message['html'],
                    parseMode: RichParseMode::HTML,
                    media: $bindings,
                    cancellation: $cancellation
                );
            } elseif ($method === 'sendPhoto') {
                $file = self::download_photo($payload['photo'], $deadline, $files);
                $this->client->messages->sendMedia(
                    peer: $peer,
                    media: ['_' => 'inputMediaUploadedPhoto', 'file' => $file],
                    message: $payload['caption'] ?? '',
                    parse_mode: ParseMode::HTML,
                    cancellation: $cancellation
                );
            } else {
                $album = [];
                foreach ($payload['media'] as $item) {
                    $album[] = [
                        '_' => 'inputSingleMedia',
                        'media' => [
                            '_' => 'inputMediaUploadedPhoto',
                            'file' => self::download_photo($item['media'], $deadline, $files)
                        ],
                        'message' => $item['caption'] ?? '',
                        'parse_mode' => ParseMode::HTML
                    ];
                }
                $this->client->messages->sendMultiMedia(peer: $peer, multi_media: $album, cancellation: $cancellation);
            }
            return true;
        } catch (PeerNotInDbException $error) {
            return self::unknown_channel();
        } catch (Throwable $error) {
            return new WP_Error('telegram_mtproxy_unconfirmed', 'Не удалось подтвердить публикацию через MTProxy. Проверьте доступность прокси, права бота и ссылки на фотографии.');
        } finally {
            foreach ($files as $file) {
                wp_delete_file($file);
            }
        }
    }

    private static function download_photo(string $url, float $deadline, array &$files): LocalFile
    {
        $remaining = (int) floor($deadline - microtime(true));
        if ($remaining < 1) {
            throw new RuntimeException('Photo download timed out.');
        }
        $file = download_url($url, min(12, $remaining));
        if (is_wp_error($file)) {
            throw new RuntimeException('Photo download failed.');
        }
        $files[] = $file;
        return new LocalFile($file);
    }
}
