<?php

class LibraryReportsMax
{
    const API_URL = 'https://platform-api2.max.ru';
    const MESSAGES_URL = self::API_URL . '/messages';
    const MAX_TEXT_LENGTH = 4000;
    const MAX_ATTACHMENTS = 12;

    public static function prepare_event_text(?string $title, string $description, int $image_count = 0, string $event_url = '', string $footer = '')
    {
        $extra_tags = ['mark', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'];
        $text = ($title === null ? '' : '<b>' . esc_html($title) . "</b>\n\n")
            . LibraryReportsCommon::format_publication_description($description, $extra_tags);
        if ($image_count > self::MAX_ATTACHMENTS) {
            $gallery_url = esc_url($event_url, ['http', 'https']);
            if ($gallery_url === '') {
                return new WP_Error('max_event_url_missing', 'Не удалось получить ссылку на страницу мероприятия для публикации в MAX.');
            }
            $text .= ($text === '' ? '' : "\n\n") . '<a href="' . $gallery_url . '">Все фотографии</a>';
        }
        $text = LibraryReportsCommon::append_publication_footer(
            $text,
            LibraryReportsCommon::format_publication_description($footer, $extra_tags)
        );

        if (!preg_match('/\A.{0,' . self::MAX_TEXT_LENGTH . '}\z/su', $text)) {
            return new WP_Error('max_text_too_long', 'Для публикации в MAX сократите название и описание до 4000 символов с учётом разметки.');
        }
        return $text;
    }

    public static function publish_event(
        ?string $title,
        string $description,
        array $image_urls,
        string $event_url,
        string $footer = '',
        int $scheduled_at = 0,
        string $idempotency_key = ''
    )
    {
        $token = get_option(LibraryReportsSettings::SETTINGS_OPT_MAX_TOKEN, '');
        $channel_id = get_option(LibraryReportsSettings::SETTINGS_OPT_MAX_CHANNEL_ID, '');
        if ($token === '' || $channel_id === '') {
            return new WP_Error('max_settings_missing', 'Для публикации в MAX укажите API-ключ и ID канала в настройках.');
        }

        $text = self::prepare_event_text($title, $description, count($image_urls), $event_url, $footer);
        if (is_wp_error($text)) {
            return $text;
        }
        $attachments = [];
        foreach (array_slice($image_urls, 0, self::MAX_ATTACHMENTS) as $image_url) {
            if (!$image_url || !preg_match('~\Ahttps?://~i', $image_url)) {
                return new WP_Error('max_image_url_missing', 'Для публикации в MAX фотографии должны быть доступны по прямым ссылкам.');
            }
            $attachments[] = [
                'type' => 'image',
                'payload' => ['url' => $image_url]
            ];
        }

        $data = [
            'text' => $text,
            'format' => 'html',
            'attachments' => $attachments
        ];
        $request = self::request_args($token);
        $endpoint = self::MESSAGES_URL;
        if ($scheduled_at) {
            if ($scheduled_at <= time() || $scheduled_at > time() + 365 * DAY_IN_SECONDS) {
                return new WP_Error('max_schedule_date', 'В MAX можно запланировать публикацию на будущее время в пределах 365 дней.');
            }
            $endpoint = self::API_URL . '/scheduled-messages';
            $data['scheduled_at'] = $scheduled_at * 1000;
            $request['headers']['Idempotency-key'] = $idempotency_key ?: wp_generate_uuid4();
        }
        $body = wp_json_encode($data);
        if ($body === false) {
            return new WP_Error('max_invalid_data', 'Не удалось подготовить мероприятие для публикации в MAX.');
        }

        $request['headers']['Content-Type'] = 'application/json';
        $request['body'] = $body;

        $url = add_query_arg([
            'chat_id' => $channel_id,
            'disable_link_preview' => 'true'
        ], $endpoint);
        $response = wp_remote_post($url, $request);
        if (is_wp_error($response)) {
            return new WP_Error('max_request_failed', 'Не удалось подтвердить публикацию в MAX. Проверьте подключение WordPress к API MAX.');
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $result = json_decode(wp_remote_retrieve_body($response), true);
        if ($status === 200 && !empty($result['message']['body']['mid'])) {
            return true;
        }
        if ($status === 401) {
            return new WP_Error('max_invalid_token', 'MAX отклонил API-ключ. Проверьте его в настройках.');
        }
        if ($status === 403 || $status === 404) {
            if ($scheduled_at && $status === 403) {
                return new WP_Error('max_schedule_permission_missing', 'Для отложенной публикации в канале MAX проверьте права бота на чтение, публикацию, редактирование и удаление постов.');
            }
            return new WP_Error('max_channel_unavailable', 'Проверьте ID канала MAX и право бота публиковать посты в канале.');
        }

        return new WP_Error('max_unconfirmed', "Не удалось подтвердить публикацию в MAX (HTTP $status).");
    }

    public static function check_connection(#[\SensitiveParameter] string $token, string $channel_id)
    {
        if ($token === '' || $channel_id === '') {
            return new WP_Error('max_settings_missing', 'Введите API-ключ MAX и ID канала.');
        }

        $chat_path = '/chats/' . rawurlencode($channel_id);
        $channel = self::get_connection_data($chat_path, $token);
        if (is_wp_error($channel)) {
            return $channel;
        }
        if ((string) ($channel['chat_id'] ?? '') !== $channel_id || !isset($channel['type'], $channel['status'])) {
            return new WP_Error('max_channel_unconfirmed', 'MAX не подтвердил данные канала. Проверьте его ID.');
        }
        if ($channel['type'] !== 'channel') {
            return new WP_Error('max_not_a_channel', 'По этому ID MAX нашёл чат или диалог. Укажите ID канала.');
        }
        if ($channel['status'] !== 'active') {
            return new WP_Error('max_channel_inactive', 'Канал недоступен боту. Проверьте, что канал активен и бот добавлен в него.');
        }

        $member = self::get_connection_data($chat_path . '/members/me', $token);
        if (is_wp_error($member)) {
            return $member;
        }
        $permissions = $member['permissions'] ?? [];
        if (($member['is_owner'] ?? false) === true
            || (($member['is_admin'] ?? false) === true && is_array($permissions)
                && (in_array('write', $permissions, true) || in_array('post_edit_delete_message', $permissions, true)))) {
            return true;
        }
        return new WP_Error('max_channel_permission_missing', 'Назначьте бота администратором канала MAX и разрешите ему публиковать посты.');
    }

    private static function get_connection_data(string $path, #[\SensitiveParameter] string $token)
    {
        $response = wp_remote_get(self::API_URL . $path, self::request_args($token));
        if (is_wp_error($response)) {
            return new WP_Error('max_request_failed', 'Проверьте подключение WordPress к API MAX.');
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $result = json_decode(wp_remote_retrieve_body($response), true, 512, JSON_BIGINT_AS_STRING);
        if ($status === 200 && is_array($result)) {
            return $result;
        }
        return match ($status) {
            401 => new WP_Error('max_invalid_token', 'MAX отклонил API-ключ. Проверьте его в настройках.'),
            403, 404 => new WP_Error('max_channel_unavailable', 'Проверьте ID канала MAX и убедитесь, что бот добавлен в канал.'),
            429 => new WP_Error('max_rate_limited', 'MAX временно ограничил запросы. Повторите проверку позже.'),
            default => new WP_Error('max_unconfirmed', "Не удалось подтвердить подключение к API MAX (HTTP $status).")
        };
    }

    private static function request_args(#[\SensitiveParameter] string $token): array
    {
        return [
            'headers' => ['Authorization' => $token],
            'timeout' => 15,
            'redirection' => 0,
            'sslverify' => true,
            'sslcertificates' => __DIR__ . '/certificates/russian-trusted-root-ca.crt'
        ];
    }
}
