<?php

class LibraryReportsAddEvent
{
    const PAGE_NAME = 'library-reports-add-event';
    const MAX_IMAGE_SIDE = 5000;
    const MAX_IMAGE_RATIO = 20;
    const MAX_IMAGE_BYTES = 5 * MB_IN_BYTES;
    const GETIMAGE_ACTION = 'library_reports_get_image_action';
    const ADD_EVENT_ACTION = 'library_reports_add_event_action';
    const CHECK_PUBLICATION_ACTION = 'library_reports_check_event_publication';
    const RETRY_PUBLICATION_ACTION = 'library_reports_retry_event_publication';
    const PUBLICATION_META_PREFIX = '_library_reports_publication_';
    const PUBLICATIONS = [
        'duplicateInMax' => [LibraryReportsMax::class, 'MAX', LibraryReportsSettings::MAX_CHECK_ACTION],
        'duplicateInTelegram' => [LibraryReportsTelegram::class, 'Telegram', LibraryReportsSettings::TELEGRAM_CHECK_ACTION],
        'duplicateInVk' => [LibraryReportsVk::class, 'ВКонтакте', LibraryReportsSettings::VK_CHECK_ACTION]
    ];

    const GALLERY_HTML = <<<EOF
    <!-- wp:gallery {"columns":%1\$s, "linkTo":"media"} -->
        <figure class="wp-block-gallery has-nested-images columns-%1\$s is-cropped">%2\$s</figure>
    <!-- /wp:gallery -->
    EOF;

    const GALLERY_IMAGE_HTML = <<<EOF
    <!-- wp:image {"id":%4\$s,"sizeSlug":"full","linkDestination":"none"} -->
    <figure class="wp-block-image size-full">
        <a href="%1\$s"><img src="%2\$s" alt="%3\$s" class="wp-image-%4\$s"/></a>
    </figure>
    <!-- /wp:image -->
    EOF;
    const MAX_IMAGES_IN_GALLERY_ROW = 3;
    const YOUTUBE_VIDEO_SNIPPET = '<!-- wp:core-embed/youtube {"url":"%1$s","type":"video","providerNameSlug":"youtube","className":"wp-embed-aspect-16-9 wp-has-aspect-ratio"} -->' .
        '<figure class="wp-block-embed-youtube wp-block-embed is-type-video is-provider-youtube wp-embed-aspect-16-9 wp-has-aspect-ratio">' .
        '<div class="wp-block-embed__wrapper">"%1$s</div></figure><!-- /wp:core-embed/youtube -->';


    public static function create_menu()
    {
        add_submenu_page(
            LibraryReportsFrontend::PAGE_NAME,
            'Добавить мероприятие',
            'Добавить мероприятие',
            'edit_posts',
            self::PAGE_NAME,
            array('LibraryReportsAddEvent', 'draw_page')
        );
    }

    public static function draw_page()
    {
?>
        <style>
            div#mainImagePreview,
            div#restImagesPreview {
                padding-top: 10px;
            }

            div#mainImagePreview img:not(:first-child),
            div#restImagesPreview img:not(:first-child) {
                padding-left: 10px;
            }

            #datepicker {
                background-color: #fff;
                cursor: pointer;
            }

        </style>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            <div id="lr_notifications"></div>
            <template id="lr-event-unknown-result">
                <div class="notice notice-warning" role="alert">
                    <p>Не удалось получить результат отправки. Мероприятие могло уже сохраниться.
                        Перед повторной отправкой проверьте <a href="<?php echo esc_url(admin_url('edit.php')); ?>" target="_blank" rel="noopener">список записей (откроется в новой вкладке)</a>.
                    </p>
                </div>
            </template>
            <div id="lr-publication-retries"></div>
            <form action="<?php echo admin_url('admin.php'); ?>" method="post" id="library-reports-add-event-form"
                data-max-image-side="<?php echo esc_attr(self::MAX_IMAGE_SIDE); ?>"
                data-max-image-ratio="<?php echo esc_attr(self::MAX_IMAGE_RATIO); ?>"
                data-max-image-bytes="<?php echo esc_attr(self::MAX_IMAGE_BYTES); ?>"
                data-publication-check-action="<?php echo esc_attr(self::CHECK_PUBLICATION_ACTION); ?>"
                data-publication-retry-action="<?php echo esc_attr(self::RETRY_PUBLICATION_ACTION); ?>">
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="library">Библиотека</label></th>
                        <td>
                            <?php
                            echo LibraryReportsCommon::create_library_select_input('library');
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="datepicker">Дата</label></th>
                        <td><input type="text" autocomplete="off" id="datepicker" readonly name="eventDate"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="eventTime">Время</label></th>
                        <td>
                            <input type="time" autocomplete="off" name="eventTime" id="eventTime"
                                aria-describedby="lr-schedule-status lr-event-timezone">
                            <p id="lr-event-timezone" class="description">
                                Часовой пояс сайта: <?php echo esc_html(wp_timezone_string()); ?>
                            </p>
                            <p id="lr-schedule-status" role="status" data-timezone="<?php echo esc_attr(wp_timezone_string()); ?>"></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="eventName">Название</label></th>
                        <td><input type="text" autocomplete="off" name="eventName" id="eventName" style="width:100%"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="eventDescription">Описание</label></th>
                        <td>
                            <?php LibraryReportsCommon::render_description_editor('eventDescription'); ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Описание для кросспостинга</th>
                        <td>
                            <label for="useMessengerDescription">
                                <input type="checkbox" name="useMessengerDescription" id="useMessengerDescription" value="1"
                                    aria-controls="lr-messenger-description-editor" />
                                Использовать отдельное описание для MAX, Telegram и ВКонтакте
                            </label>
                            <div id="lr-messenger-description-editor" hidden>
                                <?php LibraryReportsCommon::render_description_editor('messengerDescription', '', true); ?>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Главная фотография</th>
                        <td>
                            <input type="hidden" name="mainImageId" id="mainImageId" value="" />
                            <input type='button' class="button-primary" value="Выбрать изображение" id="mainImageBtn" />
                            <p class="description">Для каждой фотографии, включая снимки галереи, действуют ограничения до 5 МБ, до 5000 пикселей по каждой стороне и соотношение сторон до 20:1.</p>
                            <div id="mainImagePreview"></div>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Остальные фотографии</th>
                        <td>
                            <input type="hidden" name="restImagesIds" id="restImagesIds" value="" />
                            <input type='button' class="button-primary" value="Выбрать изображения" id="restImagesBtn" />
                            <div id="restImagesPreview"></div>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Публикация в MAX</th>
                        <td>
                            <label for="duplicateInMax">
                                <input type="checkbox" name="duplicateInMax" id="duplicateInMax" value="1" disabled
                                    data-publication aria-describedby="duplicateInMax-status" />
                                Дублировать мероприятие в канале MAX
                            </label>
                            <?php self::render_publication_check_status('duplicateInMax'); ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Публикация в Telegram</th>
                        <td>
                            <label for="duplicateInTelegram">
                                <input type="checkbox" name="duplicateInTelegram" id="duplicateInTelegram" value="1" disabled
                                    data-publication aria-describedby="duplicateInTelegram-status" />
                                Дублировать мероприятие в канале Telegram
                            </label>
                            <?php self::render_publication_check_status('duplicateInTelegram'); ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Публикация ВКонтакте</th>
                        <td>
                            <label for="duplicateInVk">
                                <input type="checkbox" name="duplicateInVk" id="duplicateInVk" value="1" disabled
                                    data-publication aria-describedby="duplicateInVk-status" />
                                Дублировать мероприятие на стене сообщества ВКонтакте
                            </label>
                            <?php self::render_publication_check_status('duplicateInVk'); ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Заголовок при кросспостинге</th>
                        <td>
                            <input type="hidden" name="includeMessengerTitle" value="0" />
                            <label for="includeMessengerTitle">
                                <input type="checkbox" name="includeMessengerTitle" id="includeMessengerTitle" value="1" checked />
                                Добавлять название мероприятия в MAX, Telegram и ВКонтакте
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="publicationFooter">Текст в конце публикации</label></th>
                        <td>
                            <input type="hidden" name="includePublicationFooter" value="0" />
                            <label for="includePublicationFooter">
                                <input type="checkbox" name="includePublicationFooter" id="includePublicationFooter"
                                    value="1" aria-controls="lr-publication-footer-editor" checked />
                                Добавлять текст в конце публикаций в MAX, Telegram и ВКонтакте
                            </label>
                            <div id="lr-publication-footer-editor">
                                <?php LibraryReportsCommon::render_description_editor('publicationFooter', LibraryReportsSettings::get_publication_footer()); ?>
                                <p class="description">Изменения в этом поле действуют только для текущего мероприятия.</p>
                            </div>
                        </td>
                    </tr>
                </table>
                <input type="hidden" name="action" value="<?php echo self::ADD_EVENT_ACTION ?>" />
                <?php
                wp_nonce_field(self::ADD_EVENT_ACTION);
                submit_button('Добавить мероприятие', 'primary', 'addEventBtn');
                ?>
            </form>
            <?php LibraryReportsCommon::render_emoji_picker(); ?>
        </div>
<?php
    }

    private static function render_publication_check_status(string $field)
    {
    ?>
        <p id="<?php echo esc_attr($field); ?>-status" class="description" role="status">Проверяем подключение…</p>
        <div id="<?php echo esc_attr($field); ?>-retry" hidden>
            <button type="button" class="button">Попробовать ещё раз</button>
        </div>
    <?php
    }

    public static function ajax_get_image()
    {
        if (isset($_GET['id'])) {
            $image = wp_get_attachment_image(filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT), 'medium', false, array('id' => 'myprefix-preview-image'));
            $data = array(
                'image'    => $image,
            );
            wp_send_json_success($data);
        } else {
            wp_send_json_error();
        }
        exit();
    }

    public static function ajax_check_publication()
    {
        if (!current_user_can('edit_posts') || !check_ajax_referer(self::ADD_EVENT_ACTION, '_wpnonce', false)) {
            wp_send_json_error('Перезагрузите страницу и повторите проверку подключения.', 403);
        }

        $field = $_POST['publication'] ?? '';
        if (!is_string($field) || !isset(self::PUBLICATIONS[$field])) {
            wp_send_json_error('Не удалось определить площадку для проверки подключения.', 400);
        }
        $retry = ($_POST['retry'] ?? '') === '1';
        $result = LibraryReportsSettings::check_saved_publication(self::PUBLICATIONS[$field][2], $retry);
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }
        wp_send_json_success();
    }

    public static function ajax_add_event()
    {
        if (!current_user_can('edit_posts') || !check_ajax_referer(self::ADD_EVENT_ACTION, '_wpnonce', false)) {
            wp_send_json_error(
                LibraryReportsCommon::get_wp_notification("Ошибка, перезагрузите страницу и попробуйте еще раз")
            );
        }

        $event = self::read_event($_POST);
        if (is_wp_error($event)) {
            wp_send_json_error(LibraryReportsCommon::get_wp_notification(esc_html($event->get_error_message())));
        }

        $gallery = self::build_gallery($event);
        if (is_wp_error($gallery)) {
            wp_send_json_error(LibraryReportsCommon::get_wp_notification(esc_html($gallery->get_error_message())));
        }

        $publications = self::prepare_publications($_POST, $event, count($gallery['images']));
        if (is_wp_error($publications)) {
            $notice = LibraryReportsCommon::get_wp_notification(esc_html($publications->get_error_message()));
            if ($publications->get_error_code() === 'messenger_description') {
                wp_send_json_error(['notice' => $notice, 'showMessengerDescription' => true]);
            }
            wp_send_json_error($notice);
        }

        $post_data = self::event_post_data($event, $gallery);
        $post_id = self::insert_event($post_data, $event['scheduled_at']);
        if (is_wp_error($post_id) || !$post_id) {
            wp_send_json_error(LibraryReportsCommon::get_wp_notification('Ошибка вставки записи'));
        }

        wp_send_json_success(self::publish_to_channels($post_id, $publications, $gallery, $event['scheduled_at']));
    }

    private static function read_event(array $input)
    {
        $date = $input['eventDate'] ?? '';
        $clock = $input['eventTime'] ?? '';
        if (!is_string($date) || !is_string($clock)
            || !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $date)
            || !preg_match('/\A[0-9]{2}:[0-9]{2}\z/', $clock)) {
            return new WP_Error('invalid_date', 'Введите корректную дату и время.');
        }
        $post_date = "$date $clock:00";
        $publication_date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $post_date, wp_timezone());
        if (!$publication_date || $publication_date->format('Y-m-d H:i:s') !== $post_date) {
            return new WP_Error('invalid_date', 'Введите корректную дату и время.');
        }
        $timestamp = $publication_date->getTimestamp();
        $scheduled_at = $timestamp > time() ? $timestamp : 0;

        $title = sanitize_text_field($input['eventName'] ?? '');
        if ($title === '') {
            return new WP_Error('empty_title', 'Введите название мероприятия');
        }
        $description = $input['eventDescription'] ?? '';
        if (!is_string($description) || $description === '') {
            return new WP_Error('empty_description', 'Введите описание мероприятия');
        }

        return [
            'title' => $title,
            'description' => $description,
            'post_date' => $post_date,
            'timestamp' => $timestamp,
            'scheduled_at' => $scheduled_at,
            'library' => $input['library'] ?? '',
            'main_image' => is_string($input['mainImageId'] ?? null) ? $input['mainImageId'] : '',
            'rest_images' => is_string($input['restImagesIds'] ?? null) ? $input['restImagesIds'] : ''
        ];
    }

    private static function build_gallery(array $event)
    {
        $id_options = ['options' => ['min_range' => 1]];
        $thumbnail = filter_var(explode(',', $event['main_image'])[0], FILTER_VALIDATE_INT, $id_options);
        if (!$thumbnail || !wp_get_attachment_image($thumbnail, 'thumbnail')) {
            return new WP_Error('missing_thumbnail', 'Выберите главную фотографию');
        }

        $images = [$thumbnail => null];
        foreach (explode(',', $event['rest_images']) as $value) {
            $value = trim($value);
            if ($value === '') {
                continue;
            }
            $id = filter_var($value, FILTER_VALIDATE_INT, $id_options);
            if (!$id) {
                return new WP_Error('invalid_image_id', 'Проверьте выбор дополнительных фотографий.');
            }
            $images[$id] = null;
        }

        $html = '';
        $alt = esc_attr(wp_unslash($event['title']));
        foreach (array_keys($images) as $img) {
            $preview_url = wp_get_attachment_image_url($img, 'medium');
            $full_url = wp_get_attachment_image_url($img, 'full');
            if (!wp_get_attachment_image($img) || !$preview_url || !$full_url) {
                return new WP_Error('missing_image', "Фотография №$img недоступна. Удалите её из выбранных фотографий или замените.");
            }
            $path = get_attached_file($img);
            $size = $path ? wp_filesize($path) : 0;
            $dimensions = $path ? wp_getimagesize($path) : false;
            $metadata = (!$size || !$dimensions) ? wp_get_attachment_metadata($img) : [];
            $size = $size ?: (int) ($metadata['filesize'] ?? 0);
            if ($size <= 0 || $size > self::MAX_IMAGE_BYTES) {
                $message = $size <= 0
                    ? "Не удалось определить размер фотографии №$img. Выберите другой файл."
                    : "Фотография №$img превышает 5 МБ. Выберите файл меньшего размера.";
                return new WP_Error('invalid_image_size', $message);
            }
            if (!$dimensions) {
                $dimensions = [$metadata['width'] ?? 0, $metadata['height'] ?? 0];
            }
            $error = self::image_dimensions_error($dimensions);
            if ($error !== '') {
                return new WP_Error('invalid_image_dimensions', "Фотография №$img. $error");
            }
            $images[$img] = $full_url;
            $html .= sprintf(
                self::GALLERY_IMAGE_HTML,
                esc_url($full_url),
                esc_url($preview_url),
                $alt,
                $img
            );
        }

        $columns = min(self::MAX_IMAGES_IN_GALLERY_ROW, count($images));
        return [
            'html' => sprintf(self::GALLERY_HTML, $columns, $html),
            'images' => $images
        ];
    }

    private static function prepare_publications(array $input, array $event, int $image_count)
    {
        $selected = array_filter(
            self::PUBLICATIONS,
            static fn($field) => ($input[$field] ?? '') === '1',
            ARRAY_FILTER_USE_KEY
        );
        $publication_errors = [];
        foreach ($selected as $field => [, , $check_action]) {
            if ($event['scheduled_at'] && $field === 'duplicateInTelegram') {
                continue; // Check Telegram when the queue delivers the post.
            }
            $connection = LibraryReportsSettings::check_saved_publication($check_action);
            if (is_wp_error($connection)) {
                $publication_errors[$field] = $connection;
            }
        }
        $publication_title = ($input['includeMessengerTitle'] ?? '1') === '0' ? null : wp_unslash($event['title']);
        $publication_description = wp_unslash($event['description']);
        $publication_footer = '';
        if ($selected && ($input['includePublicationFooter'] ?? '1') === '1') {
            $footer = $input['publicationFooter'] ?? null;
            $publication_footer = LibraryReportsSettings::sanitize_publication_footer(
                $footer === null ? LibraryReportsSettings::get_publication_footer() : wp_unslash($footer)
            );
        }

        $use_custom_description = ($input['useMessengerDescription'] ?? '') === '1';
        if ($selected && $use_custom_description) {
            $custom_description = $input['messengerDescription'] ?? '';
            $publication_description = is_string($custom_description) ? wp_unslash($custom_description) : '';
            $plain_description = html_entity_decode(wp_strip_all_tags($publication_description), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (!preg_match('/[^\s\p{Z}]/u', $plain_description)) {
                return new WP_Error('messenger_description', 'Заполните поле «Описание для кросспостинга».');
            }
        }

        $publishers = array_diff_key($selected, $publication_errors);
        if (isset($publishers['duplicateInMax']) || isset($publishers['duplicateInTelegram'])) {
            $needs_max_gallery = isset($publishers['duplicateInMax']) && $image_count > LibraryReportsMax::MAX_ATTACHMENTS;
            // Reserve enough room for a short gallery link before WordPress assigns the post ID.
            $validation = LibraryReportsMax::prepare_event_text(
                $publication_title,
                $publication_description,
                $needs_max_gallery ? $image_count : 0,
                $needs_max_gallery ? home_url('?p=' . PHP_INT_MAX) : '',
                $publication_footer
            );
            if (is_wp_error($validation)) {
                if ($validation->get_error_code() !== 'max_text_too_long') {
                    return $validation;
                }
                $limit = LibraryReportsMax::MAX_TEXT_LENGTH;
                $message = $use_custom_description
                    ? "Сократите «Описание для кросспостинга». Лимит публикации в мессенджерах — $limit символов с учётом заголовка и разметки."
                    : "Текст публикации в мессенджерах превышает $limit символов. Заполните более короткое «Описание для кросспостинга».";
                if ($publication_footer !== '') {
                    $message .= ' Можно также сократить или отключить текст в конце публикации.';
                }
                return new WP_Error('messenger_description', $message);
            }
        }

        return [
            'selected' => $selected,
            'errors' => $publication_errors,
            'title' => $publication_title,
            'description' => $publication_description,
            'footer' => $publication_footer
        ];
    }

    private static function event_post_data(array $event, array $gallery): array
    {
        $libraries = json_decode(get_option(LibraryReportsSettings::SETTINGS_OPT_LIBRARIES));
        $category = '1'; // без рубрики
        foreach ($libraries as $lib) {
            if (
                $lib->id == $event['library']
                && category_exists((int)$lib->category)
            )
                $category = (int)$lib->category;
        }

        return [
            'post_title'    => $event['title'],
            'post_content'  => $event['description'] . $gallery['html'],
            'post_type'     => 'post',
            'post_date'     => $event['post_date'],
            'post_date_gmt' => gmdate('Y-m-d H:i:s', $event['timestamp']),
            'post_status'   => $event['scheduled_at'] ? 'future' : 'publish',
            'post_category' => [$category],
            'meta_input'    => ['_thumbnail_id' => array_key_first($gallery['images'])]
        ];
    }

    private static function publish_to_channels(int $post_id, array $publications, array $gallery, int $scheduled_at)
    {
        $permalink = $scheduled_at ? get_preview_post_link($post_id) : get_post_permalink($post_id);
        $link = esc_url($permalink);
        $notification = $scheduled_at
            ? "Мероприятие запланировано. <a href='$link'>Предпросмотр</a>"
            : "Мероприятие добавлено. <a href='$link'>Посмотреть</a>";
        $image_count = count($gallery['images']);
        $publication_failed = false;
        $retries = [];
        foreach ($publications['selected'] as $field => [$publisher, $channel]) {
            $payload = [
                'title' => $publications['title'],
                'description' => $publications['description'],
                'images' => $publisher === LibraryReportsVk::class
                    ? array_keys($gallery['images'])
                    : array_values($gallery['images']),
                'footer' => $publications['footer'],
                'scheduled_at' => $scheduled_at
            ];
            if ($scheduled_at && $publisher === LibraryReportsMax::class) {
                $payload['idempotency_key'] = wp_generate_uuid4();
            }
            $publication = $publications['errors'][$field] ?? self::publish_event($post_id, $publisher, $payload);
            if (is_wp_error($publication)) {
                $publication_failed = true;
                $state = ['status' => 'failed', 'attempt' => 0, 'payload' => $payload];
                if (add_post_meta($post_id, self::PUBLICATION_META_PREFIX . $field, wp_slash($state), true)) {
                    $retries[] = ['field' => $field, 'channel' => $channel, 'error' => $publication->get_error_message()];
                } else {
                    $notification .= '<br>' . esc_html($publication->get_error_message())
                        . ' Не удалось сохранить данные для повторной отправки в ' . esc_html($channel) . '.';
                }
                continue;
            }

            $notification .= '<br>' . esc_html(self::publication_success_message($field, $image_count, $scheduled_at));
            if ($scheduled_at && $field === 'duplicateInTelegram') {
                $queue_url = esc_url(LibraryReportsScheduled::page_url());
                $notification .= " <a href='$queue_url'>Открыть очередь Telegram</a>.";
            }
        }

        $notice = LibraryReportsCommon::get_wp_notification($notification, $publication_failed);
        if ($retries) {
            return [
                'notice' => $notice,
                'postId' => $post_id,
                'retryNonce' => wp_create_nonce(self::RETRY_PUBLICATION_ACTION . '_' . $post_id),
                'publicationRetries' => $retries
            ];
        }
        return $notice;
    }

    private static function insert_event(array $post_data, int $scheduled_at)
    {
        if (!$scheduled_at) {
            return wp_insert_post($post_data, true);
        }

        // Core normally publishes a future post immediately when it is less than a minute away.
        $keep_future = static function (array $data, array $postarr, array $original) {
            if (!empty($original['library_reports_schedule'])) {
                $data['post_status'] = 'future';
            }
            return $data;
        };
        $post_data['library_reports_schedule'] = true;
        add_filter('wp_insert_post_data', $keep_future, 10, 3);
        try {
            return wp_insert_post($post_data, true);
        } finally {
            remove_filter('wp_insert_post_data', $keep_future, 10);
        }
    }

    public static function ajax_retry_publication()
    {
        $post_id = filter_var($_POST['postId'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$post_id || !current_user_can('edit_posts')
            || !check_ajax_referer(self::RETRY_PUBLICATION_ACTION . '_' . $post_id, '_wpnonce', false)) {
            wp_send_json_error('Нет доступа к повторной отправке этого мероприятия.', 403);
        }
        $post = get_post($post_id);
        if (!$post || $post->post_type !== 'post' || !in_array($post->post_status, ['publish', 'future'], true)
            || ((int) $post->post_author !== get_current_user_id() && !current_user_can('edit_post', $post_id))) {
            wp_send_json_error('Это мероприятие недоступно для повторной отправки.', 403);
        }

        $field = $_POST['publication'] ?? '';
        if (!is_string($field) || !isset(self::PUBLICATIONS[$field])) {
            wp_send_json_error('Не удалось определить площадку для повторной отправки.', 400);
        }
        [$publisher, , $check_action] = self::PUBLICATIONS[$field];
        $meta_key = self::PUBLICATION_META_PREFIX . $field;
        $state = get_post_meta($post_id, $meta_key, true);
        if (($state['status'] ?? '') === 'sent') {
            wp_send_json_success(self::publication_success_message($field, $state['image_count'], $state['scheduled_at'] ?? 0));
        }
        if (($state['status'] ?? '') === 'sending') {
            wp_send_json_error('Повторная отправка уже началась. Проверьте, появился ли пост на площадке.', 409);
        }
        if (($state['status'] ?? '') !== 'failed') {
            wp_send_json_error('Для этой площадки нет публикации, ожидающей повторной отправки.', 404);
        }

        $scheduled_at = $state['payload']['scheduled_at'] ?? 0;
        $use_queue = $scheduled_at && $publisher === LibraryReportsTelegram::class;
        if (!$use_queue) {
            $connection = LibraryReportsSettings::check_saved_publication($check_action, true);
            if (is_wp_error($connection)) {
                wp_send_json_error($connection->get_error_message());
            }
            if ($scheduled_at <= time() && $post->post_status === 'publish') {
                $scheduled_at = 0;
            }
        }

        // Match the previous attempt so concurrent requests cannot both send the same post.
        $sending = $state;
        $sending['status'] = 'sending';
        ++$sending['attempt'];
        if (!update_post_meta($post_id, $meta_key, wp_slash($sending), $state)) {
            wp_send_json_error('Состояние публикации изменилось. Нажмите «Попробовать ещё раз», чтобы проверить результат.', 409);
        }

        $payload = $sending['payload'];
        $payload['scheduled_at'] = $scheduled_at;
        $publication = self::publish_event($post_id, $publisher, $payload);
        if (is_wp_error($publication)) {
            $failed = $sending;
            $failed['status'] = 'failed';
            update_post_meta($post_id, $meta_key, wp_slash($failed), $sending);
            wp_send_json_error($publication->get_error_message());
        }

        $image_count = count($sending['payload']['images']);
        $sent = ['status' => 'sent', 'image_count' => $image_count];
        if ($scheduled_at) {
            $sent['scheduled_at'] = $scheduled_at;
        }
        update_post_meta($post_id, $meta_key, $sent, $sending);
        wp_send_json_success(self::publication_success_message($field, $image_count, $scheduled_at));
    }

    private static function publish_event(int $post_id, string $publisher, array $payload)
    {
        $scheduled_at = $payload['scheduled_at'] ?? 0;
        if ($scheduled_at && $publisher === LibraryReportsTelegram::class) {
            return LibraryReportsScheduled::enqueue($post_id, $scheduled_at, $payload);
        }
        $event_url = $scheduled_at ? home_url('?p=' . $post_id) : get_post_permalink($post_id);
        $image_count = count($payload['images']);
        if ($publisher === LibraryReportsMax::class && $image_count > LibraryReportsMax::MAX_ATTACHMENTS
            && is_wp_error(LibraryReportsMax::prepare_event_text(
                $payload['title'], $payload['description'], $image_count, $event_url, $payload['footer']
            ))) {
            $event_url = home_url('?p=' . $post_id);
        }
        $arguments = [
            $payload['title'],
            $payload['description'],
            $payload['images'],
            $event_url,
            $payload['footer']
        ];
        if ($scheduled_at) {
            $arguments[] = $scheduled_at;
            if ($publisher === LibraryReportsMax::class) {
                $arguments[] = $payload['idempotency_key'];
            }
        }
        return $publisher::publish_event(...$arguments);
    }

    private static function publication_success_message(string $field, int $image_count, int $scheduled_at = 0): string
    {
        [$publisher, $channel] = self::PUBLICATIONS[$field];
        $message = $publisher === LibraryReportsVk::class
            ? 'Мероприятие опубликовано на стене сообщества ВКонтакте.'
            : "Мероприятие опубликовано в канале $channel.";
        if ($scheduled_at) {
            $message = $field === 'duplicateInTelegram'
                ? 'Публикация добавлена в очередь Telegram.'
                : "Отложенная публикация запланирована в $channel.";
        }
        if ($image_count > $publisher::MAX_ATTACHMENTS) {
            $message .= sprintf(
                ' В %s %s первые %d фотографий. Остальные доступны в галерее на сайте.',
                $channel,
                $scheduled_at ? 'будут прикреплены' : 'прикреплены',
                $publisher::MAX_ATTACHMENTS
            );
        }
        return $message;
    }

    public static function limit_upload_size(int $bytes): int
    {
        return min($bytes, self::MAX_IMAGE_BYTES);
    }

    public static function limit_media_upload(array $settings): array
    {
        $settings['multipart_params']['library_reports_event'] = '1';
        return $settings;
    }

    private static function image_dimensions_error(array $dimensions): string
    {
        [$width, $height] = $dimensions;
        if ($width <= 0 || $height <= 0) {
            return 'Не удалось определить размеры изображения. Выберите другой файл.';
        }
        if (max($width, $height) > self::MAX_IMAGE_SIDE) {
            return 'Ширина и высота изображения должны быть не больше 5000 пикселей каждая.';
        }
        if (max($width, $height) > self::MAX_IMAGE_RATIO * min($width, $height)) {
            return 'Длинная сторона изображения может быть максимум в 20 раз больше короткой.';
        }
        return '';
    }

    public static function check_media_upload(array $file): array
    {
        if (($_POST['library_reports_event'] ?? '') !== '1' || !empty($file['error'])) {
            return $file;
        }
        if ($file['size'] > self::MAX_IMAGE_BYTES) {
            $file['error'] = 'Размер файла превышает 5 МБ. Выберите файл меньшего размера.';
        } elseif (strpos($file['type'], 'image/') === 0) {
            $error = self::image_dimensions_error(wp_getimagesize($file['tmp_name']) ?: [0, 0]);
            if ($error !== '') {
                $file['error'] = $error;
            }
        }
        return $file;
    }

    public static function enqueue_styles_scripts()
    {
        LibraryReportsCommon::enqueue_description_editor_assets();
        add_filter('upload_size_limit', [self::class, 'limit_upload_size']);
        add_filter('plupload_default_settings', [self::class, 'limit_media_upload']);
        wp_enqueue_media();
        wp_enqueue_script('jquery-ui-datepicker');
        wp_enqueue_style('jquery-ui', 'https://code.jquery.com/ui/1.13.1/themes/base/jquery-ui.css');
        $script = 'library-reports-add-event-script.js';
        wp_enqueue_script(
            'library_report_script',
            plugins_url($script, __FILE__),
            ['quicktags'],
            (string) filemtime(__DIR__ . '/' . $script),
            true
        );
    }
}

add_action('admin_menu', array('LibraryReportsAddEvent', 'create_menu'));

if (isset($_GET['page']) && $_GET['page'] == LibraryReportsAddEvent::PAGE_NAME) {
    add_action('admin_enqueue_scripts', array('LibraryReportsAddEvent', 'enqueue_styles_scripts'));
}

if (wp_doing_ajax()) {
    add_filter('wp_handle_upload_prefilter', [LibraryReportsAddEvent::class, 'check_media_upload']);
    add_action('wp_ajax_' . LibraryReportsAddEvent::GETIMAGE_ACTION, array('LibraryReportsAddEvent', 'ajax_get_image'));
    add_action('wp_ajax_' . LibraryReportsAddEvent::ADD_EVENT_ACTION, array('LibraryReportsAddEvent', 'ajax_add_event'));
    add_action('wp_ajax_' . LibraryReportsAddEvent::CHECK_PUBLICATION_ACTION, [LibraryReportsAddEvent::class, 'ajax_check_publication']);
    add_action('wp_ajax_' . LibraryReportsAddEvent::RETRY_PUBLICATION_ACTION, [LibraryReportsAddEvent::class, 'ajax_retry_publication']);
}
