<?php

class LibraryReportsTelegram
{
    const API_URL = 'https://api.telegram.org/bot';
    const MAX_ATTACHMENTS = 10;
    const MAX_CAPTION_LENGTH = 1024;
    const MAX_TEXT_LENGTH = 4096;

    public static function is_configured(): bool
    {
        return get_option(LibraryReportsSettings::SETTINGS_OPT_TELEGRAM_TOKEN, '') !== ''
            && get_option(LibraryReportsSettings::SETTINGS_OPT_TELEGRAM_CHANNEL_ID, '') !== '';
    }

    public static function publish_event(?string $title, string $description, array $image_urls, string $event_url, string $footer = '')
    {
        if (!self::is_configured()) {
            return new WP_Error('telegram_settings_missing', 'Для публикации в Telegram укажите токен бота и ID канала в настройках.');
        }

        $text = ($title === null ? '' : '<b>' . esc_html($title) . "</b>\n\n")
            . LibraryReportsCommon::format_publication_description($description, ['strike']);
        if (count($image_urls) > self::MAX_ATTACHMENTS) {
            $gallery_url = esc_url($event_url, ['http', 'https']);
            if ($gallery_url === '') {
                return new WP_Error('telegram_event_url_missing', 'Не удалось получить ссылку на галерею для публикации в Telegram.');
            }
            $text .= ($text === '' ? '' : "\n\n") . '<a href="' . $gallery_url . '">Все фотографии</a>';
        }
        $text = LibraryReportsCommon::append_publication_footer(
            $text,
            LibraryReportsCommon::format_publication_description($footer, ['strike'])
        );

        // Telegram accepts numeric entities and only four named entities in HTML posts.
        $text = preg_replace_callback('/&[a-z][a-z0-9]*;/i', static function ($match) {
            return htmlspecialchars(html_entity_decode($match[0], ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8');
        }, $text);
        $plain_text = html_entity_decode(wp_strip_all_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (!preg_match('/\A.{0,' . self::MAX_TEXT_LENGTH . '}\z/su', $plain_text)) {
            return new WP_Error('telegram_text_too_long', 'Для публикации в Telegram сократите общий текст до 4096 символов с учётом заголовка и текста в конце.');
        }
        $has_text = preg_match('/[^\s\p{Z}]/u', $plain_text) === 1;

        $media = [];
        foreach (array_slice($image_urls, 0, self::MAX_ATTACHMENTS) as $image_url) {
            if (!$image_url || !preg_match('~\Ahttps?://~i', $image_url)) {
                return new WP_Error('telegram_image_url_missing', 'Для публикации в Telegram фотографии должны быть доступны по прямым ссылкам.');
            }
            $media[] = ['type' => 'photo', 'media' => $image_url];
        }
        if (!$has_text && !$media) {
            return new WP_Error('telegram_text_missing', 'Для публикации в Telegram добавьте текст или фотографии.');
        }

        $token = get_option(LibraryReportsSettings::SETTINGS_OPT_TELEGRAM_TOKEN);
        $proxy = get_option(LibraryReportsSettings::SETTINGS_OPT_TELEGRAM_PROXY, '');
        $mtproxy = LibraryReportsTelegramMtProxy::parse_link($proxy);
        if ($mtproxy === null) {
            $send = static fn($method, $payload) => self::send($token, $proxy, $method, $payload);
        } else {
            $client = LibraryReportsTelegramMtProxy::connect($token, $mtproxy);
            if (is_wp_error($client)) {
                return $client;
            }
            $send = [$client, 'send'];
        }

        $payload = ['chat_id' => get_option(LibraryReportsSettings::SETTINGS_OPT_TELEGRAM_CHANNEL_ID)];
        if (!$media) {
            return $send('sendMessage', $payload + [
                'text' => $text,
                'parse_mode' => 'HTML',
                'link_preview_options' => ['is_disabled' => true]
            ]);
        }
        if ($has_text && !preg_match('/\A.{1,' . self::MAX_CAPTION_LENGTH . '}\z/su', $plain_text)) {
            return $send('sendRichMessage', $payload + ['rich_message' => self::rich_message($text, $media)]);
        }

        $caption = $has_text ? ['caption' => $text, 'parse_mode' => 'HTML'] : [];
        if (count($media) === 1) {
            return $send('sendPhoto', $payload + ['photo' => $media[0]['media']] + $caption);
        }

        $media[0] += $caption;
        return $send('sendMediaGroup', $payload + ['media' => $media]);
    }

    private static function rich_message(string $text, array $media): array
    {
        $bindings = [];
        $photos = '';
        foreach ($media as $index => $photo) {
            $id = 'photo-' . ($index + 1);
            $bindings[] = ['id' => $id, 'media' => $photo];
            $photos .= '<img src="tg://photo?id=' . $id . '"/>';
        }
        if (count($bindings) > 1) {
            $photos = '<tg-collage>' . $photos . '</tg-collage>';
        }
        return ['html' => wpautop($text) . $photos, 'media' => $bindings];
    }

    public static function check_connection(
        #[\SensitiveParameter] string $token,
        string $channel,
        #[\SensitiveParameter] string $proxy,
        string $api_id,
        #[\SensitiveParameter] string $api_hash
    ) {
        if ($token === '' || $channel === '') {
            return new WP_Error('telegram_settings_missing', 'Введите токен бота и ID канала или @username.');
        }

        $mtproxy = LibraryReportsTelegramMtProxy::parse_link($proxy);
        if ($mtproxy !== null) {
            $client = LibraryReportsTelegramMtProxy::connect($token, $mtproxy, $api_id, $api_hash);
            return is_wp_error($client) ? $client : $client->check_channel($channel);
        }

        $bot = self::request($token, $proxy, 'getMe', []);
        if (is_wp_error($bot)) {
            return $bot;
        }
        if (empty($bot['id'])) {
            return new WP_Error('telegram_bot_unknown', 'Telegram не вернул данные бота. Проверьте токен.');
        }

        $chat = self::request($token, $proxy, 'getChat', ['chat_id' => $channel]);
        if (is_wp_error($chat)) {
            return $chat;
        }
        $type = $chat['type'] ?? '';
        if ($type !== 'channel') {
            $message = match ($type) {
                'supergroup' => 'По этому ID Telegram нашёл супергруппу. Скопируйте ссылку на пост из ленты канала.',
                'group' => 'По этому ID Telegram нашёл группу. Укажите ID или @username канала.',
                'private' => 'По этому ID Telegram нашёл личный чат. Укажите ID или @username канала.',
                default => 'Telegram не вернул тип чата. Проверьте ID или @username канала.'
            };
            $linked_chat_id = $chat['linked_chat_id'] ?? null;
            if ($type === 'supergroup' && (is_int($linked_chat_id) || is_string($linked_chat_id))
                && preg_match('/\A-[1-9][0-9]{0,18}\z/', (string) $linked_chat_id)) {
                $message = "По этому ID Telegram нашёл группу обсуждения. Введите ID связанного канала $linked_chat_id и повторите проверку.";
            }
            return new WP_Error('telegram_not_a_channel', $message);
        }
        if (empty($chat['id'])) {
            return new WP_Error('telegram_channel_id_missing', 'Telegram не вернул ID канала. Проверьте ID или @username в настройках.');
        }

        $member = self::request($token, $proxy, 'getChatMember', ['chat_id' => $chat['id'], 'user_id' => $bot['id']]);
        if (is_wp_error($member)) {
            return $member;
        }
        $status = $member['status'] ?? '';
        if ($status === 'creator' || ($status === 'administrator' && ($member['can_post_messages'] ?? false) === true)) {
            return true;
        }
        return new WP_Error('telegram_channel_permission_missing', 'У бота нет права публиковать сообщения в этом канале. Проверьте права администратора.');
    }

    private static function send(string $token, string $proxy, string $method, array $payload)
    {
        $result = self::request($token, $proxy, $method, $payload);
        if (is_wp_error($result)) {
            return $result;
        }
        $message = $method === 'sendMediaGroup' ? ($result[0] ?? []) : $result;
        if (!empty($message['message_id'])) {
            return true;
        }
        return new WP_Error('telegram_unconfirmed', 'Не удалось подтвердить публикацию в Telegram.');
    }

    private static function request(
        #[\SensitiveParameter] string $token,
        #[\SensitiveParameter] string $proxy,
        string $method,
        array $payload
    ) {
        $url = self::API_URL . $token . '/' . $method;
        $body = wp_json_encode((object) $payload);
        if ($body === false) {
            return new WP_Error('telegram_invalid_data', 'Не удалось подготовить запрос к Telegram.');
        }

        if ($proxy === '') {
            $response = wp_remote_post($url, [
                'headers' => ['Content-Type' => 'application/json'],
                'body' => $body,
                'timeout' => 15,
                'redirection' => 0,
                'sslverify' => true
            ]);
            if (is_wp_error($response)) {
                return new WP_Error('telegram_request_failed', 'Проверьте подключение WordPress к Telegram Bot API.');
            }
            $status = (int) wp_remote_retrieve_response_code($response);
            $response_body = wp_remote_retrieve_body($response);
        } else {
            $response = self::send_via_proxy($url, $proxy, $body);
            if (is_wp_error($response)) {
                return $response;
            }
            [$status, $response_body] = $response;
        }

        $result = json_decode($response_body, true, 512, JSON_BIGINT_AS_STRING);
        if ($status === 200 && ($result['ok'] ?? false) === true && is_array($result['result'] ?? null)) {
            return $result['result'];
        }
        if ($status === 401 || $status === 404) {
            return new WP_Error('telegram_invalid_token', 'Telegram отклонил токен бота. Проверьте его в настройках.');
        }
        if ($status === 403 || ($status === 400 && in_array($method, ['getChat', 'getChatMember'], true))) {
            return new WP_Error('telegram_channel_unavailable', 'Проверьте ID канала Telegram и право бота публиковать посты в канале.');
        }
        if ($status === 429) {
            return new WP_Error('telegram_rate_limited', 'Telegram временно ограничил запросы от бота.');
        }

        return new WP_Error('telegram_unconfirmed', "Ошибка ответа Telegram Bot API (HTTP $status).");
    }

    private static function send_via_proxy(string $url, string $proxy, string $body)
    {
        if ((new WP_Http())->block_request($url)) {
            return new WP_Error('telegram_request_blocked', 'Настройки WordPress запрещают запросы к Telegram Bot API.');
        }
        if (!function_exists('curl_init')) {
            return new WP_Error('telegram_proxy_requires_curl', 'Для подключения к Telegram через прокси включите расширение PHP cURL.');
        }

        $curl = curl_init($url);
        if ($curl === false) {
            return new WP_Error('telegram_proxy_failed', 'Не удалось начать запрос к Telegram через прокси.');
        }
        $options_set = curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROXY => $proxy,
            CURLOPT_NOPROXY => ''
        ]);
        $response_body = $options_set ? curl_exec($curl) : false;
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        unset($curl);

        if ($response_body === false || $status === 0 || $status === 407) {
            return new WP_Error('telegram_proxy_failed', 'Ошибка подключения к Telegram через прокси. Проверьте адрес прокси, доступ к нему и данные для входа.');
        }

        return [$status, $response_body];
    }
}
