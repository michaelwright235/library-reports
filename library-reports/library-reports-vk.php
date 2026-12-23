<?php

class LibraryReportsVk
{
    const API_URL = 'https://api.vk.com/method/';
    const API_VERSION = '5.199';
    const MAX_ATTACHMENTS = 10;

    public static function is_configured(): bool
    {
        return get_option(LibraryReportsSettings::SETTINGS_OPT_VK_GROUP_ID, '') !== ''
            && get_option(LibraryReportsSettings::SETTINGS_OPT_VK_USER_TOKEN, '') !== '';
    }

    public static function publish_event(
        ?string $title,
        string $description,
        array $image_ids,
        string $event_url,
        string $footer = '',
        int $scheduled_at = 0
    )
    {
        if (!self::is_configured()) {
            return self::missing_settings();
        }
        if ($scheduled_at && $scheduled_at <= time()) {
            return new WP_Error('vk_schedule_date', 'Время отложенной публикации ВКонтакте уже наступило.');
        }

        $description = self::format_plain_text($description);
        $message = $title === null ? $description : trim($title . "\n\n" . $description);
        if (count($image_ids) > self::MAX_ATTACHMENTS) {
            $gallery_url = esc_url_raw($event_url, ['http', 'https']);
            if ($gallery_url === '') {
                return new WP_Error('vk_gallery_missing', 'Не удалось получить ссылку на галерею для публикации ВКонтакте.');
            }
            $message = trim($message . "\n\nВсе фотографии в галерее на сайте\n" . $gallery_url);
        }
        $message = LibraryReportsCommon::append_publication_footer($message, self::format_plain_text($footer));
        if (!$image_ids && !preg_match('/[^\s\p{Z}]/u', $message)) {
            return new WP_Error('vk_content_missing', 'Для публикации ВКонтакте добавьте текст или фотографии.');
        }

        $group_id = get_option(LibraryReportsSettings::SETTINGS_OPT_VK_GROUP_ID);
        $user_token = get_option(LibraryReportsSettings::SETTINGS_OPT_VK_USER_TOKEN);
        $group_token = get_option(LibraryReportsSettings::SETTINGS_OPT_VK_GROUP_TOKEN, '');
        $album_id = get_option(LibraryReportsSettings::SETTINGS_OPT_VK_ALBUM_ID, '');
        $destination = self::photo_destination($group_id, $album_id);
        $attachments = [];
        if ($image_ids) {
            $upload_url = self::get_upload_url($destination, $user_token);
            if (is_wp_error($upload_url)) {
                return $upload_url;
            }

            foreach (array_slice($image_ids, 0, self::MAX_ATTACHMENTS) as $image_id) {
                $attachment = self::upload_photo($image_id, $upload_url, $destination, $user_token);
                if (is_wp_error($attachment)) {
                    return $attachment;
                }
                $attachments[] = $attachment;
            }
        }

        $params = [
            'owner_id' => '-' . $group_id,
            'from_group' => 1,
            'message' => $message,
            'attachments' => implode(',', $attachments)
        ];
        if ($scheduled_at) {
            if ($scheduled_at <= time()) {
                return new WP_Error('vk_schedule_date', 'Время отложенной публикации ВКонтакте уже наступило.');
            }
            $params['publish_date'] = $scheduled_at;
        }
        $post = self::request('wall.post', $scheduled_at ? $user_token : ($group_token ?: $user_token), $params);
        if (is_wp_error($post)) {
            return $post;
        }
        if (!filter_var($post['post_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
            return new WP_Error('vk_unconfirmed', 'Не удалось подтвердить публикацию ВКонтакте.');
        }
        return true;
    }

    private static function format_plain_text(string $description): string
    {
        $description = LibraryReportsCommon::format_publication_description($description, ['strike']);
        $description = preg_replace_callback(
            '~<a\s+[^>]*?href\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))[^>]*>(.*?)</a>~is',
            static function ($match) {
                $url = $match[1] ?: ($match[2] ?: $match[3]);
                return $url === $match[4] ? $url : $match[4] . ' (' . $url . ')';
            },
            $description
        );
        return trim(html_entity_decode(wp_strip_all_tags($description), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public static function check_connection(
        string $group_id,
        #[\SensitiveParameter] string $user_token,
        #[\SensitiveParameter] string $group_token,
        string $album_id = ''
    ) {
        if ($group_id === '' || $user_token === '') {
            return self::missing_settings();
        }

        $response = self::request('groups.getById', $group_token ?: $user_token, ['group_id' => $group_id]);
        if (is_wp_error($response)) {
            return $response;
        }
        $group = ($response['groups'] ?? $response)[0] ?? [];
        if ((string) ($group['id'] ?? '') !== $group_id) {
            return new WP_Error('vk_group_missing', 'VK API не вернул указанное сообщество. Проверьте его ID.');
        }

        if ($group_token !== '') {
            $response = self::request('groups.getTokenPermissions', $group_token, []);
            if (is_wp_error($response)) {
                return $response;
            }
            // VK's community permission mask uses 8192 for access to the wall.
            if (((int) ($response['mask'] ?? 0) & 8192) === 0) {
                return new WP_Error('vk_wall_permission', 'У ключа сообщества ВКонтакте нет доступа к стене.');
            }
        }

        $upload_url = self::get_upload_url(self::photo_destination($group_id, $album_id), $user_token);
        return is_wp_error($upload_url) ? $upload_url : true;
    }

    private static function missing_settings(): WP_Error
    {
        return new WP_Error('vk_settings_missing', 'Для публикации ВКонтакте укажите ID сообщества и токен пользователя в настройках.');
    }

    private static function photo_destination(string $group_id, string $album_id): array
    {
        $destination = ['group_id' => $group_id];
        if ($album_id !== '') {
            $destination['album_id'] = $album_id;
        }
        return $destination;
    }

    private static function get_upload_url(array $destination, #[\SensitiveParameter] string $token)
    {
        if (!function_exists('curl_init')) {
            return new WP_Error('vk_curl_missing', 'Для загрузки фотографий ВКонтакте включите расширение PHP cURL.');
        }

        $method = isset($destination['album_id']) ? 'photos.getUploadServer' : 'photos.getWallUploadServer';
        $response = self::request($method, $token, $destination);
        if (is_wp_error($response)) {
            return $response;
        }
        $url = $response['upload_url'] ?? '';
        if (!is_string($url) || wp_parse_url($url, PHP_URL_SCHEME) !== 'https'
            || !wp_http_validate_url($url) || (new WP_Http())->block_request($url)) {
            return new WP_Error('vk_upload_url_invalid', 'WordPress не может использовать адрес загрузки фотографий ВКонтакте.');
        }
        return $url;
    }

    private static function upload_photo(int $image_id, string $upload_url, array $destination, #[\SensitiveParameter] string $token)
    {
        $to_album = isset($destination['album_id']);
        $path = get_attached_file($image_id);
        $temporary_files = [];
        if (!$path || !is_file($path) || !is_readable($path)) {
            $image_url = wp_get_attachment_image_url($image_id, 'full');
            $path = $image_url ? download_url($image_url, 15) : false;
            if (!$path || is_wp_error($path)) {
                return new WP_Error('vk_image_unavailable', "Не удалось получить фотографию №$image_id из медиатеки для публикации ВКонтакте.");
            }
            $temporary_files[] = $path;
        }

        try {
            $mime = wp_get_image_mime($path);
            $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif'];
            if ($mime && !isset($extensions[$mime])) {
                $editor = wp_get_image_editor($path);
                $temp = is_wp_error($editor) ? false : wp_tempnam('library-reports-vk');
                if ($temp) {
                    $temporary_files[] = $temp;
                    $temporary_files[] = $temp . '.jpg';
                    $converted = $editor->save($temp . '.jpg', 'image/jpeg');
                    if (!is_wp_error($converted)) {
                        $path = $converted['path'];
                        $mime = $converted['mime-type'];
                        $temporary_files[] = $path;
                    }
                    unset($editor);
                }
            }
            if (!isset($extensions[$mime])) {
                return new WP_Error('vk_image_type', "WordPress не смог подготовить фотографию №$image_id для ВКонтакте. Выберите файл в формате JPG, PNG или GIF.");
            }

            $curl = curl_init($upload_url);
            if ($curl === false) {
                return new WP_Error('vk_upload_failed', 'Не удалось начать загрузку фотографии ВКонтакте.');
            }
            $options_set = curl_setopt_array($curl, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => [($to_album ? 'file1' : 'photo') => new CURLFile($path, $mime, 'photo.' . $extensions[$mime])],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2
            ]);
            $body = $options_set ? curl_exec($curl) : false;
            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            unset($curl);
            $upload = is_string($body) ? json_decode($body, true) : null;
        } finally {
            foreach (array_unique($temporary_files) as $temporary_file) {
                wp_delete_file($temporary_file);
            }
        }

        $photo_field = $to_album ? 'photos_list' : 'photo';
        $photo_data = $upload[$photo_field] ?? null;
        if ($status !== 200 || empty($upload['server'])
            || !is_string($upload['hash'] ?? null) || $upload['hash'] === ''
            || !is_string($photo_data) || in_array($photo_data, ['', '[]'], true)) {
            return new WP_Error('vk_upload_failed', "Не удалось загрузить фотографию №$image_id ВКонтакте.");
        }
        $method = $to_album ? 'photos.save' : 'photos.saveWallPhoto';
        $saved = self::request($method, $token, $destination + [
            'server' => $upload['server'],
            'hash' => $upload['hash'],
            $photo_field => $photo_data
        ]);
        if (is_wp_error($saved)) {
            return $saved;
        }
        $photo = $saved[0] ?? [];
        if (empty($photo['owner_id']) || empty($photo['id'])) {
            return new WP_Error('vk_photo_unconfirmed', "VK API не подтвердил сохранение фотографии №$image_id.");
        }
        if ($to_album && ((string) $photo['owner_id'] !== '-' . $destination['group_id']
                || (string) ($photo['album_id'] ?? '') !== $destination['album_id'])) {
            return new WP_Error('vk_album_photo_unconfirmed', "VK API не подтвердил, что фотография №$image_id сохранена в указанном альбоме сообщества.");
        }

        $access_key = empty($photo['access_key']) ? '' : '_' . $photo['access_key'];
        return 'photo' . $photo['owner_id'] . '_' . $photo['id'] . $access_key;
    }

    private static function request(string $method, #[\SensitiveParameter] string $token, array $params)
    {
        $args = [
            'body' => $params + ['access_token' => $token, 'v' => self::API_VERSION],
            'timeout' => 10,
            'redirection' => 0,
            'sslverify' => true
        ];
        $attempt = 0;
        do {
            if ($attempt++ > 0) {
                usleep(1000000);
            }
            $response = wp_remote_post(self::API_URL . $method, $args);
            if (is_wp_error($response)) {
                return new WP_Error('vk_request_failed', 'Не удалось получить ответ от VK API. Проверьте подключение WordPress к ВКонтакте.');
            }
            $status = (int) wp_remote_retrieve_response_code($response);
            $result = json_decode(wp_remote_retrieve_body($response), true, 512, JSON_BIGINT_AS_STRING);
            $code = (int) ($result['error']['error_code'] ?? 0);
        } while ($code === 6 && $attempt < 2);

        if ($status === 200 && $code === 0 && is_array($result['response'] ?? null)) {
            return $result['response'];
        }

        $message = match ($code) {
            5 => "VK API отклонил токен для $method. Проверьте его срок действия и настройки доступа.",
            6, 9, 29 => 'ВКонтакте временно ограничивает запросы к API.',
            7, 15, 27, 28, 214 => "VK API отказал в доступе к $method (ошибка $code). Проверьте тип токена, его права и ID сообщества.",
            default => $code
                ? "Ошибка VK API в $method (код $code)."
                : "Не удалось получить подтверждение от VK API для $method (HTTP $status)."
        };
        return new WP_Error('vk_api_error', $message);
    }
}
