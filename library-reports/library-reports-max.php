<?php

class LibraryReportsMax
{
    const MESSAGES_URL = 'https://platform-api2.max.ru/messages';
    const MAX_TEXT_LENGTH = 4000;
    const MAX_ATTACHMENTS = 12;

    public static function publish_event(string $title, string $description, array $image_urls, string $event_url)
    {
        $token = get_option(LibraryReportsSettings::SETTINGS_OPT_MAX_TOKEN, '');
        $channel_id = get_option(LibraryReportsSettings::SETTINGS_OPT_MAX_CHANNEL_ID, '');
        if ($token === '' || $channel_id === '') {
            return new WP_Error('max_settings_missing', 'Для публикации в MAX укажите API-ключ и ID канала в настройках.');
        }

        $text = '<b>' . esc_html($title) . "</b>\n\n" . self::format_description($description);
        if (count($image_urls) > self::MAX_ATTACHMENTS) {
            $gallery_url = esc_url($event_url, ['http', 'https']);
            if ($gallery_url === '') {
                return new WP_Error('max_event_url_missing', 'Не удалось получить ссылку на страницу мероприятия для публикации в MAX.');
            }
            $text .= "\n\n" . '<a href="' . $gallery_url . '">Все фотографии</a>';
        }

        if (!preg_match('/\A.{0,' . self::MAX_TEXT_LENGTH . '}\z/su', $text)) {
            return new WP_Error('max_text_too_long', 'Для публикации в MAX сократите название и описание до 4000 символов с учётом разметки.');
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

        $body = wp_json_encode([
            'text' => $text,
            'format' => 'html',
            'attachments' => $attachments
        ]);
        if ($body === false) {
            return new WP_Error('max_invalid_data', 'Не удалось подготовить мероприятие для публикации в MAX.');
        }

        $request = [
            'headers' => [
                'Authorization' => $token,
                'Content-Type' => 'application/json'
            ],
            'body' => $body,
            'timeout' => 15,
            'redirection' => 0,
            'sslverify' => true,
            'sslcertificates' => __DIR__ . '/certificates/russian-trusted-root-ca.crt'
        ];

        $url = add_query_arg([
            'chat_id' => $channel_id,
            'disable_link_preview' => 'true'
        ], self::MESSAGES_URL);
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
            return new WP_Error('max_channel_unavailable', 'Проверьте ID канала MAX и право бота публиковать посты в канале.');
        }

        return new WP_Error('max_unconfirmed', "Не удалось подтвердить публикацию в MAX (HTTP $status).");
    }

    private static function format_description(string $description): string
    {
        $description = preg_replace('~<br\b[^>]*>~i', "\n", $description);
        $description = preg_replace('~</(?:p|div|blockquote|h[1-6])\s*>~i', "$0\n", $description);
        $tags = array_fill_keys([
            'b', 'strong', 'i', 'em', 'u', 'ins', 's', 'del', 'code', 'pre', 'mark', 'blockquote',
            'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li'
        ], []);
        $tags['a'] = ['href' => true];

        $description = wp_kses($description, $tags, ['http', 'https']);

        return trim(self::format_lists($description));
    }

    private static function format_lists(string $description): string
    {
        $parts = preg_split('~[ \t\r\n]*(</?(?:ul|ol|li)\s*>)[ \t\r\n]*~i', $description, -1, PREG_SPLIT_DELIM_CAPTURE);
        $list_numbers = [];
        $text = '';

        foreach ($parts as $index => $part) {
            if ($index % 2 === 0) {
                $text .= $part;
                continue;
            }

            $tag = strtolower(trim($part, "<>/ \t\r\n"));
            $closing = $part[1] === '/';
            if ($tag !== 'li') {
                if (!$closing) {
                    $list_numbers[] = $tag === 'ol' ? 1 : null;
                    continue;
                }
                array_pop($list_numbers);
            }

            if ($text !== '' && substr($text, -1) !== "\n") {
                $text .= "\n";
            }
            if ($tag === 'li' && !$closing) {
                $level = count($list_numbers) - 1;
                $marker = '•';
                if (isset($list_numbers[$level])) {
                    $marker = $list_numbers[$level]++ . '.';
                }
                $text .= str_repeat("\u{00a0}", 2 * max($level, 0)) . $marker . ' ';
            }
        }

        return $text;
    }
}
