<?php

class LibraryReportsSettings
{

    const SETTINGS_SECTION_NAME = 'library-reports-general-section';
    const SETTINGS_PAGE = 'library-reports-settings';
    const SETTINGS_OPT_LIBRARIES = 'library_reports_libraries';
    const SETTINGS_OPT_EDIT_TIME = 'library_reports_edit_time';
    const SETTINGS_OPT_PUBLICATION_FOOTER = 'library_reports_publication_footer_html';
    const SETTINGS_OPT_PLAIN_PUBLICATION_FOOTER = 'library_reports_publication_footer';
    const SETTINGS_OPT_MAX_TOKEN = 'library_reports_max_token';
    const SETTINGS_OPT_MAX_CHANNEL_ID = 'library_reports_max_channel_id';
    const MAX_CHECK_ACTION = 'library_reports_check_max';
    const SETTINGS_OPT_TELEGRAM_TOKEN = 'library_reports_telegram_token';
    const SETTINGS_OPT_TELEGRAM_CHANNEL_ID = 'library_reports_telegram_channel_id';
    const SETTINGS_OPT_TELEGRAM_PROXY = 'library_reports_telegram_proxy';
    const SETTINGS_OPT_TELEGRAM_API_ID = 'library_reports_telegram_api_id';
    const SETTINGS_OPT_TELEGRAM_API_HASH = 'library_reports_telegram_api_hash';
    const TELEGRAM_CHECK_ACTION = 'library_reports_check_telegram';
    const SETTINGS_OPT_VK_GROUP_ID = 'library_reports_vk_group_id';
    const SETTINGS_OPT_VK_ALBUM_ID = 'library_reports_vk_album_id';
    const SETTINGS_OPT_VK_USER_TOKEN = 'library_reports_vk_user_token';
    const SETTINGS_OPT_VK_GROUP_TOKEN = 'library_reports_vk_group_token';
    const VK_CHECK_ACTION = 'library_reports_check_vk';
    const SETTINGS_IMPORT_ACTION = 'library_reports_import';

    public static function create_menu()
    {
        add_submenu_page(
            LibraryReportsFrontend::PAGE_NAME,
            'Настройки отчетности',
            'Настройки',
            'manage_options',
            self::SETTINGS_PAGE,
            array('LibraryReportsSettings', 'draw_page')
        );
    }

    public static function draw_page()
    {
        // проверка роли пользователя
        if (! current_user_can('manage_options')) {
            return;
        }

?>
        <script>
            var libraryReportsUsers =
                <?php
                $users = get_users();
                echo '[';
                foreach ($users as $user) {
                    echo "{id: '$user->id', name: '$user->display_name'},";
                }
                echo ']';
                ?>;
            var libraryReportsCategories =
                <?php
                $categories = get_categories([
                    'taxonomy'     => 'category',
                    'type'         => 'post',
                    'orderby'      => 'name',
                    'order'        => 'ASC',
                ]);
                echo '[';
                foreach ($categories as $category) {
                    echo "{id: '$category->term_id', name: '$category->name'},";
                }
                echo ']';
                ?>;
        </script>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            <?php
            // The admin header may have already displayed and consumed the Settings API notices.
            if (!empty($_GET['settings-updated']) && get_transient('settings_errors')) {
                settings_errors();
            }
            ?>
            <form action="options.php" method="post" id="library-reports-settings-form">
                <?php
                // output security fields for the registered setting "wporg"
                settings_fields(self::SETTINGS_PAGE);
                // output setting sections and their fields
                // (sections are registered for "wporg", each field is registered to a specific section)
                do_settings_sections(self::SETTINGS_PAGE);
                // output save settings button
                submit_button('Сохранить настройки');
                ?>
            </form>
            <form action="<?php echo admin_url('admin-post.php'); ?>" method="post" enctype="multipart/form-data">
                <input type="file" name="importReportsFile">
                <input type="hidden" name="action" value="<?php echo self::SETTINGS_IMPORT_ACTION ?>" />
                <?php wp_nonce_field(self::SETTINGS_IMPORT_ACTION); ?>
                <button type="submit">Импорт</button>
            </form>
            <?php LibraryReportsCommon::render_emoji_picker(); ?>
        </div>
    <?php
    }

    public static function init_settings()
    {
        add_settings_section(
            self::SETTINGS_SECTION_NAME,
            '',
            null,
            self::SETTINGS_PAGE
        );

        add_settings_field(
            self::SETTINGS_OPT_LIBRARIES,
            'Библиотеки',
            array('LibraryReportsSettings', 'libraries_callback'),
            self::SETTINGS_PAGE,
            self::SETTINGS_SECTION_NAME,
            array(
                'id' => self::SETTINGS_OPT_LIBRARIES,
                'option_name' => self::SETTINGS_OPT_LIBRARIES,
            )
        );
        register_setting(
            self::SETTINGS_PAGE,
            self::SETTINGS_OPT_LIBRARIES,
            array(
                'sanitize_callback' => array('LibraryReportsSettings', 'sanitize_libraries'),
                'default' => '{}'
            )
        );

        add_settings_field(
            self::SETTINGS_OPT_EDIT_TIME,
            'Время редактирования (в днях)',
            array('LibraryReportsSettings', 'edit_time_callback'),
            self::SETTINGS_PAGE,
            self::SETTINGS_SECTION_NAME,
            array(
                'option_name' => self::SETTINGS_OPT_EDIT_TIME,
                'label_for' => self::SETTINGS_OPT_EDIT_TIME
            )
        );
        register_setting(
            self::SETTINGS_PAGE,
            self::SETTINGS_OPT_EDIT_TIME,
            array(
                'sanitize_callback' => array('LibraryReportsSettings', 'sanitize_edit_time'),
                'default' => '1'
            )
        );

        add_settings_field(
            self::SETTINGS_OPT_PUBLICATION_FOOTER,
            'Текст в конце публикаций',
            [self::class, 'publication_footer_callback'],
            self::SETTINGS_PAGE,
            self::SETTINGS_SECTION_NAME,
            ['label_for' => self::SETTINGS_OPT_PUBLICATION_FOOTER]
        );
        register_setting(self::SETTINGS_PAGE, self::SETTINGS_OPT_PUBLICATION_FOOTER, [
            'type' => 'string',
            'sanitize_callback' => [self::class, 'sanitize_publication_footer'],
            'default' => null
        ]);

        add_settings_section('library-reports-max-section', 'Публикация в MAX', null, self::SETTINGS_PAGE);

        add_settings_field(
            self::SETTINGS_OPT_MAX_TOKEN,
            'API-ключ MAX',
            array('LibraryReportsSettings', 'max_token_callback'),
            self::SETTINGS_PAGE,
            'library-reports-max-section',
            array('label_for' => self::SETTINGS_OPT_MAX_TOKEN)
        );
        register_setting(self::SETTINGS_PAGE, self::SETTINGS_OPT_MAX_TOKEN, array(
            'type' => 'string',
            'sanitize_callback' => array('LibraryReportsSettings', 'sanitize_max_token'),
            'default' => ''
        ));

        add_settings_field(
            self::SETTINGS_OPT_MAX_CHANNEL_ID,
            'ID канала MAX',
            array('LibraryReportsSettings', 'max_channel_id_callback'),
            self::SETTINGS_PAGE,
            'library-reports-max-section',
            array('label_for' => self::SETTINGS_OPT_MAX_CHANNEL_ID)
        );
        register_setting(self::SETTINGS_PAGE, self::SETTINGS_OPT_MAX_CHANNEL_ID, array(
            'type' => 'string',
            'sanitize_callback' => array('LibraryReportsSettings', 'sanitize_max_channel_id'),
            'default' => ''
        ));

        self::register_publication_check(self::MAX_CHECK_ACTION, 'library-reports-max-section');
        self::register_publication_settings(self::TELEGRAM_CHECK_ACTION, 'Публикация в Telegram', self::telegram_fields());
        self::register_publication_settings(self::VK_CHECK_ACTION, 'Публикация ВКонтакте', self::vk_fields());
    }

    private static function register_publication_settings(string $action, string $title, array $fields)
    {
        add_settings_section($action, $title, null, self::SETTINGS_PAGE);
        foreach ($fields as $option => $field) {
            [$label, $sanitize, $description] = $field;
            add_settings_field($option, $label, [self::class, 'publication_field_callback'], self::SETTINGS_PAGE, $action, [
                'label_for' => $option,
                'description' => $description,
                'type' => $field[3] ?? 'text',
                'action' => $action
            ]);
            register_setting(self::SETTINGS_PAGE, $option, [
                'type' => 'string',
                'sanitize_callback' => [self::class, $sanitize],
                'default' => ''
            ]);
        }
        self::register_publication_check($action, $action);
    }

    private static function register_publication_check(string $action, string $section)
    {
        add_settings_field(
            $action . '_button',
            'Подключение',
            [self::class, 'publication_check_callback'],
            self::SETTINGS_PAGE,
            $section,
            ['action' => $action]
        );
    }

    private static function telegram_fields(): array
    {
        return [
            self::SETTINGS_OPT_TELEGRAM_TOKEN => [
                'Токен бота Telegram',
                'sanitize_telegram_token',
                'Токен бота, выданный @BotFather.'
            ],
            self::SETTINGS_OPT_TELEGRAM_CHANNEL_ID => [
                'ID канала Telegram',
                'sanitize_telegram_channel_id',
                'Числовой ID канала или @username публичного канала. Добавьте бота в администраторы канала с правом публиковать сообщения.'
            ],
            self::SETTINGS_OPT_TELEGRAM_PROXY => [
                'Прокси-сервер Telegram (необязательно)',
                'sanitize_telegram_proxy',
                'Для MTProxy вставьте ссылку tg://proxy или https://t.me/proxy с параметрами server, port и secret. Для HTTP, HTTPS и SOCKS5 укажите URL с портом. Пустое поле оставляет стандартное подключение WordPress.'
            ],
            self::SETTINGS_OPT_TELEGRAM_API_ID => [
                'Telegram api_id',
                'sanitize_telegram_api_id',
                'Для MTProxy укажите api_id приложения из my.telegram.org/apps.'
            ],
            self::SETTINGS_OPT_TELEGRAM_API_HASH => [
                'Telegram api_hash',
                'sanitize_telegram_api_hash',
                'Для MTProxy укажите api_hash того же приложения.'
            ]
        ];
    }

    private static function vk_fields(): array
    {
        return [
            self::SETTINGS_OPT_VK_GROUP_ID => [
                'ID сообщества ВКонтакте',
                'sanitize_vk_group_id',
                'Числовой ID сообщества. Например, для vk.com/club123456 укажите 123456.'
            ],
            self::SETTINGS_OPT_VK_ALBUM_ID => [
                'ID альбома сообщества (необязательно)',
                'sanitize_vk_album_id',
                'Укажите ID альбома, чтобы сохранять фотографии сразу в нём. Для ссылки vk.com/album-123456_789012 ID альбома — 789012.'
            ],
            self::SETTINGS_OPT_VK_USER_TOKEN => [
                'Токен пользователя ВКонтакте',
                'sanitize_vk_user_token',
                'Токен VK API с доступом к фотографиям (photos). Для публикации этим же токеном нужен доступ к стене (wall).',
                'password'
            ],
            self::SETTINGS_OPT_VK_GROUP_TOKEN => [
                'Токен сообщества ВКонтакте (необязательно)',
                'sanitize_vk_group_token',
                'Укажите ключ этого сообщества с доступом к стене, если вы используете отдельный токен для публикации.',
                'password'
            ]
        ];
    }

    private static function max_fields(): array
    {
        return [
            self::SETTINGS_OPT_MAX_TOKEN => ['API-ключ MAX', 'sanitize_max_token'],
            self::SETTINGS_OPT_MAX_CHANNEL_ID => ['ID канала MAX', 'sanitize_max_channel_id']
        ];
    }

    private static function read_publication_check_fields(string $action, array $fields): array
    {
        if (!current_user_can('manage_options') || !check_ajax_referer($action, '_ajax_nonce', false)) {
            wp_send_json_error('Обновите страницу настроек и попробуйте ещё раз.', 403);
        }

        $values = [];
        foreach ($fields as $option => [, $sanitize]) {
            $value = $_POST[$option] ?? '';
            if (!is_string($value)) {
                wp_send_json_error('Проверьте значения полей подключения.', 400);
            }
            $value = self::$sanitize(wp_unslash($value), true);
            if (is_wp_error($value)) {
                wp_send_json_error($value->get_error_message(), 400);
            }
            $values[$option] = $value;
        }
        return $values;
    }

    public static function ajax_check_max()
    {
        $values = self::read_publication_check_fields(self::MAX_CHECK_ACTION, self::max_fields());
        $result = self::check_publication(self::MAX_CHECK_ACTION, $values);
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }
        wp_send_json_success('Подключение работает. У бота есть право публиковать сообщения в канале MAX.');
    }

    public static function ajax_check_telegram()
    {
        $values = self::read_publication_check_fields(self::TELEGRAM_CHECK_ACTION, self::telegram_fields());
        $result = self::check_publication(self::TELEGRAM_CHECK_ACTION, $values);
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }
        wp_send_json_success('Подключение работает. У бота есть право публиковать сообщения в канале.');
    }

    public static function ajax_check_vk()
    {
        $values = self::read_publication_check_fields(self::VK_CHECK_ACTION, self::vk_fields());
        $result = self::check_publication(self::VK_CHECK_ACTION, $values);
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }
        wp_send_json_success($values[self::SETTINGS_OPT_VK_ALBUM_ID] !== ''
            ? 'Сообщество найдено, VK API выдал адрес загрузки фото в альбом.'
            : 'Сообщество найдено, VK API выдал адрес загрузки фото.');
    }

    public static function check_saved_publication(string $action, bool $refresh = false)
    {
        $fields = match ($action) {
            self::MAX_CHECK_ACTION => self::max_fields(),
            self::TELEGRAM_CHECK_ACTION => self::telegram_fields(),
            self::VK_CHECK_ACTION => self::vk_fields()
        };
        $values = [];
        foreach ($fields as $option => [, $sanitize]) {
            $value = self::$sanitize(get_option($option, ''), true);
            if (is_wp_error($value)) {
                return $value;
            }
            $values[$option] = $value;
        }

        $fingerprint = wp_hash(serialize($values));
        $cached = $refresh ? false : get_transient($action);
        if (is_array($cached) && $cached['fingerprint'] === $fingerprint) {
            return $cached['result'];
        }

        $result = self::check_publication($action, $values);
        set_transient($action, ['fingerprint' => $fingerprint, 'result' => $result], is_wp_error($result) ? 30 : 120);
        return $result;
    }

    private static function check_publication(string $action, #[\SensitiveParameter] array $values)
    {
        return match ($action) {
            self::MAX_CHECK_ACTION => LibraryReportsMax::check_connection(
                $values[self::SETTINGS_OPT_MAX_TOKEN],
                $values[self::SETTINGS_OPT_MAX_CHANNEL_ID]
            ),
            self::TELEGRAM_CHECK_ACTION => LibraryReportsTelegram::check_connection(
                $values[self::SETTINGS_OPT_TELEGRAM_TOKEN],
                $values[self::SETTINGS_OPT_TELEGRAM_CHANNEL_ID],
                $values[self::SETTINGS_OPT_TELEGRAM_PROXY],
                $values[self::SETTINGS_OPT_TELEGRAM_API_ID],
                $values[self::SETTINGS_OPT_TELEGRAM_API_HASH]
            ),
            self::VK_CHECK_ACTION => LibraryReportsVk::check_connection(
                $values[self::SETTINGS_OPT_VK_GROUP_ID],
                $values[self::SETTINGS_OPT_VK_USER_TOKEN],
                $values[self::SETTINGS_OPT_VK_GROUP_TOKEN],
                $values[self::SETTINGS_OPT_VK_ALBUM_ID]
            )
        };
    }

    public static function sanitize_vk_group_id($value, bool $checking = false)
    {
        $value = is_string($value) ? trim($value) : '';
        if ($value !== '' && !preg_match('/\A-?[1-9][0-9]{0,18}\z/', $value)) {
            return self::publication_setting_error(self::SETTINGS_OPT_VK_GROUP_ID, 'Введите числовой ID сообщества ВКонтакте.', $checking);
        }
        return ltrim($value, '-');
    }

    public static function sanitize_vk_user_token($value, bool $checking = false)
    {
        return self::sanitize_vk_token($value, self::SETTINGS_OPT_VK_USER_TOKEN, $checking);
    }

    public static function sanitize_vk_album_id($value, bool $checking = false)
    {
        $value = is_string($value) ? trim($value) : '';
        if ($value !== '' && !preg_match('/\A[1-9][0-9]{0,18}\z/', $value)) {
            return self::publication_setting_error(self::SETTINGS_OPT_VK_ALBUM_ID, 'Введите числовой ID альбома сообщества ВКонтакте.', $checking);
        }
        return $value;
    }

    public static function sanitize_vk_group_token($value, bool $checking = false)
    {
        return self::sanitize_vk_token($value, self::SETTINGS_OPT_VK_GROUP_TOKEN, $checking);
    }

    private static function sanitize_vk_token(#[\SensitiveParameter] $value, string $option, bool $checking)
    {
        $value = is_string($value) ? trim($value) : '';
        if ($value !== '' && !preg_match('/\A[A-Za-z0-9_.-]+\z/', $value)) {
            return self::publication_setting_error($option, 'Введите токен ВКонтакте из значения access_token.', $checking);
        }
        return $value;
    }

    public static function sanitize_telegram_token($value, bool $checking = false)
    {
        $value = is_string($value) ? trim($value) : '';
        if ($value !== '' && !preg_match('/\A[0-9]+:[A-Za-z0-9_-]+\z/', $value)) {
            return self::publication_setting_error(self::SETTINGS_OPT_TELEGRAM_TOKEN, 'Введите токен бота Telegram, выданный @BotFather.', $checking);
        }
        return $value;
    }

    public static function sanitize_telegram_channel_id($value, bool $checking = false)
    {
        $value = is_string($value) ? trim($value) : '';
        if ($value !== '' && !preg_match('/\A(?:-?[1-9][0-9]{0,18}|@[A-Za-z0-9_]+)\z/', $value)) {
            return self::publication_setting_error(self::SETTINGS_OPT_TELEGRAM_CHANNEL_ID, 'Введите числовой ID канала Telegram или @username.', $checking);
        }
        return $value;
    }

    public static function sanitize_telegram_proxy($value, bool $checking = false)
    {
        $value = is_string($value) ? trim($value) : '';
        if ($value === '') {
            return '';
        }
        if (LibraryReportsTelegramMtProxy::parse_link($value) !== null) {
            return $value;
        }

        $url = wp_parse_url($value);
        $host = $url['host'] ?? '';
        $valid_host = filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || (preg_match('/\A\[([a-f0-9:.]+)\]\z/i', $host, $ipv6)
                && filter_var($ipv6[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6));
        if (!preg_match('/\A[!-~]+\z/', $value)
            || !in_array($url['scheme'] ?? '', ['http', 'https', 'socks5', 'socks5h'], true)
            || !$valid_host || empty($url['port'])
            || !in_array($url['path'] ?? '', ['', '/'], true)
            || isset($url['query']) || isset($url['fragment'])) {
            return self::publication_setting_error(
                self::SETTINGS_OPT_TELEGRAM_PROXY,
                'Введите ссылку MTProxy с параметрами server, port и secret или URL HTTP, HTTPS либо SOCKS5 с портом.',
                $checking
            );
        }
        return rtrim($value, '/');
    }

    public static function sanitize_telegram_api_id($value, bool $checking = false)
    {
        $value = is_string($value) ? trim($value) : '';
        if ($value !== '' && (!preg_match('/\A[1-9][0-9]{0,9}\z/', $value) || (float) $value > 2147483647)) {
            return self::publication_setting_error(self::SETTINGS_OPT_TELEGRAM_API_ID, 'Введите числовой api_id приложения Telegram.', $checking);
        }
        return $value;
    }

    public static function sanitize_telegram_api_hash($value, bool $checking = false)
    {
        $value = is_string($value) ? trim($value) : '';
        if ($value !== '' && !preg_match('/\A[0-9a-f]{32}\z/i', $value)) {
            return self::publication_setting_error(
                self::SETTINGS_OPT_TELEGRAM_API_HASH,
                'Введите api_hash приложения Telegram из 32 шестнадцатеричных символов.',
                $checking
            );
        }
        return strtolower($value);
    }

    private static function publication_setting_error(string $option, string $message, bool $checking)
    {
        $code = $option . '_invalid';
        if ($checking) {
            return new WP_Error($code, $message);
        }
        add_settings_error('library_reports_messages', $code, $message);
        return get_option($option, '');
    }

    public static function publication_field_callback(array $args)
    {
        $option = $args['label_for'];
    ?>
        <input type="<?php echo esc_attr($args['type']); ?>" class="regular-text"
            name="<?php echo esc_attr($option); ?>" id="<?php echo esc_attr($option); ?>"
            value="<?php echo esc_attr(get_option($option, '')); ?>"
            autocomplete="<?php echo $args['type'] === 'password' ? 'new-password' : 'off'; ?>"
            autocapitalize="off" spellcheck="false" data-publication-setting="<?php echo esc_attr($args['action']); ?>"
            aria-describedby="<?php echo esc_attr($option); ?>-description" />
        <p class="description" id="<?php echo esc_attr($option); ?>-description"><?php echo esc_html($args['description']); ?></p>
    <?php
    }

    public static function publication_check_callback(array $args)
    {
        $action = $args['action'];
    ?>
        <button type="button" class="button" data-publication-check
            data-action="<?php echo esc_attr($action); ?>"
            data-nonce="<?php echo esc_attr(wp_create_nonce($action)); ?>">
            Проверить подключение
        </button>
        <p class="description" role="status"></p>
    <?php
    }

    public static function sanitize_max_token($value, bool $checking = false)
    {
        $value = is_string($value) ? trim($value) : '';
        if ($value === '') {
            return $checking ? '' : get_option(self::SETTINGS_OPT_MAX_TOKEN);
        }
        if (!preg_match('/\A[!-~]+\z/', $value)) {
            return self::publication_setting_error(self::SETTINGS_OPT_MAX_TOKEN, 'Введите API-ключ MAX без пробелов.', $checking);
        }
        return $value;
    }

    public static function sanitize_max_channel_id($value, bool $checking = false)
    {
        $value = is_string($value) ? trim($value) : '';
        if ($value !== '' && !preg_match('/\A-?[1-9][0-9]{0,18}\z/', $value)) {
            return self::publication_setting_error(self::SETTINGS_OPT_MAX_CHANNEL_ID, 'Введите числовой ID канала MAX.', $checking);
        }
        return $value;
    }

    public static function max_token_callback()
    {
        $option_name = esc_attr(self::SETTINGS_OPT_MAX_TOKEN);
        $token = get_option(self::SETTINGS_OPT_MAX_TOKEN, '');
    ?>
        <input type="text" class="regular-text" name="<?php echo $option_name; ?>" id="<?php echo $option_name; ?>"
            value="<?php echo htmlspecialchars($token, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"
            autocomplete="off" autocapitalize="off" spellcheck="false"
            data-publication-setting="<?php echo esc_attr(self::MAX_CHECK_ACTION); ?>" />
        <p class="description">
            Токен бота из настроек MAX для бизнеса.
        </p>
    <?php
    }

    public static function max_channel_id_callback()
    {
        $option_name = esc_attr(self::SETTINGS_OPT_MAX_CHANNEL_ID);
    ?>
        <input type="text" class="regular-text" name="<?php echo $option_name; ?>" id="<?php echo $option_name; ?>"
            data-publication-setting="<?php echo esc_attr(self::MAX_CHECK_ACTION); ?>"
            value="<?php echo esc_attr(get_option(self::SETTINGS_OPT_MAX_CHANNEL_ID)); ?>" />
        <p class="description">
            Введите числовой chat_id канала, в котором бот имеет право публиковать посты.
            <a href="https://dev.max.ru/docs-api/use-cases/getting-chat-id/">Как получить ID</a>
        </p>
    <?php
    }

    public static function sanitize_edit_time($val)
    {
        if (preg_match("/^\d+$/", $val) !== 1) {
            return "1";
        }
        return $val;
    }

    // Проверка введенных данных библиотек перед записью
    public static function sanitize_libraries($val)
    {
        $val = json_decode($val);
        if ($val == null) {
            return '{}';
        }

        $sanitizedLines = [];
        foreach ($val as $line) {
            $sanitizedLine = [];

            if (!is_numeric($line->id)) continue;
            foreach ($sanitizedLines as $sLine) {
                if ($sLine['id'] === $line->id) continue;
            }
            $sanitizedLine['id'] = trim($line->id);

            $sanitizedLine['name'] = esc_html(trim($line->name));

            $rights = explode(',', $line->rights);
            $newRights = [];
            foreach ($rights as $userId) {
                $userId = trim($userId);
                if (get_user_by('id', $userId) && !in_array($userId, $newRights)) {
                    $newRights[] = $userId;
                }
            }
            if (count($newRights) === 0) continue;
            $sanitizedLine['rights'] = implode(',', $newRights);

            $sanitizedLine['category'] = trim($line->category);

            $sanitizedLines[] = $sanitizedLine;
        }

        if (count($sanitizedLines) == 0) return '{}';
        return json_encode($sanitizedLines);
    }

    // Вывод таблицы библиотек
    public static function libraries_callback($val)
    {
        $data = get_option($val['option_name']);
        if (json_decode($data) == null) {
            $data = '{}';
        }
        echo "<script>const JSONdata = $data;</script>"
    ?>

        <table id="libraries_table">
            <tr>
                <td>ID (число)</td>
                <td>Название библиотеки</td>
                <td>Права на добавление/редактирование (пользователи)</td>
                <td>Категория для добавления мероприятия</td>
            </tr>
        </table>
        <button type="button" id="library_plus_btn" class="button button-primary">+</button>
        <input type="hidden" id="libraries" name="<?php echo $val['option_name']; ?>" value="<?php echo $data; ?>" />
    <?php
    }

    // Вывод поля редактирования времени редактирования
    public static function edit_time_callback($val)
    {
        $option_name = $val['option_name'];
    ?>
        <input
            type="text"
            name="<?php echo $option_name; ?>"
            id="<?php echo $option_name; ?>"
            value="<?php echo esc_attr(get_option($option_name)); ?>" />
<?php
    }

    public static function sanitize_publication_footer($value): string
    {
        if (!is_string($value)) {
            return '';
        }
        $html = trim(wp_kses_post(str_replace(["\r\n", "\r"], "\n", $value)));
        $text = html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return preg_match('/[^\s\p{Z}]/u', $text) ? $html : '';
    }

    public static function get_publication_footer(): string
    {
        $html = get_option(self::SETTINGS_OPT_PUBLICATION_FOOTER, null);
        if (is_string($html)) {
            return self::sanitize_publication_footer($html);
        }

        $text = (string) get_option(self::SETTINGS_OPT_PLAIN_PUBLICATION_FOOTER, '');
        return str_replace("\n", '<br>', htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }

    public static function publication_footer_callback(array $args)
    {
        $option = $args['label_for'];
    ?>
        <?php LibraryReportsCommon::render_description_editor($option, self::get_publication_footer()); ?>
        <p class="description">
            Текст по умолчанию для MAX, Telegram и ВКонтакте. В форме мероприятия его можно изменить или отключить.
        </p>
    <?php
    }

    public static function enqueue_styles_scripts()
    {
        LibraryReportsCommon::enqueue_description_editor_assets();
        $script = 'library-reports-settings-script.js';
        wp_enqueue_script('library_report_script', plugins_url($script, __FILE__), [], (string) filemtime(__DIR__ . '/' . $script));
    }
}

add_action('admin_menu', array('LibraryReportsSettings', 'create_menu'));
add_action('admin_init', array('LibraryReportsSettings', 'init_settings'));
add_action('wp_ajax_' . LibraryReportsSettings::MAX_CHECK_ACTION, [LibraryReportsSettings::class, 'ajax_check_max']);
add_action('wp_ajax_' . LibraryReportsSettings::TELEGRAM_CHECK_ACTION, [LibraryReportsSettings::class, 'ajax_check_telegram']);
add_action('wp_ajax_' . LibraryReportsSettings::VK_CHECK_ACTION, [LibraryReportsSettings::class, 'ajax_check_vk']);

add_action('admin_post_' . LibraryReportsSettings::SETTINGS_IMPORT_ACTION, function () {
    if (count($_FILES) === 1 && $_FILES['importReportsFile']) {
        LibraryReportsDb::import_reports(file_get_contents($_FILES['importReportsFile']['tmp_name']));
    }
    wp_redirect($_POST['_wp_http_referer']);
});

if (isset($_GET['page']) && $_GET['page'] == 'library-reports-settings') {
    add_action('admin_enqueue_scripts', array('LibraryReportsSettings', 'enqueue_styles_scripts'));
}
