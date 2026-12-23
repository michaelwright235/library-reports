<?php

class LibraryReportsAddEvent
{
    const PAGE_NAME = 'library-reports-add-event';
    const GETIMAGE_ACTION = 'library_reports_get_image_action';
    const ADD_EVENT_ACTION = 'library_reports_add_event_action';
    const CHECK_PUBLICATION_ACTION = 'library_reports_check_event_publication';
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
            <form action="<?php echo admin_url('admin.php'); ?>" method="post" id="library-reports-add-event-form"
                data-publication-check-action="<?php echo esc_attr(self::CHECK_PUBLICATION_ACTION); ?>">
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
                        <th scope="row">Дата</th>
                        <td><input type="text" autocomplete="off" id="datepicker" readonly name="eventDate"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="eventTime">Время</label></th>
                        <td><input type="time" autocomplete="off" name="eventTime" id="eventTime"></td>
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
        if (!current_user_can('edit_posts') || !check_ajax_referer(self::ADD_EVENT_ACTION, '_wpnonce', false))
            wp_send_json_error(
                LibraryReportsCommon::get_wp_notification("Ошибка, перезагрузите страницу и попробуйте еще раз")
            );

        $post_date = $_POST['eventDate'] . ' ' . $_POST['eventTime'] . ':00';

        if (!DateTime::createFromFormat('Y-m-d H:i:s', $post_date))
            wp_send_json_error(
                LibraryReportsCommon::get_wp_notification("Введите верную дату")
            );

        $post_title = sanitize_text_field($_POST['eventName']);
        if (strlen($post_title) == 0)
            wp_send_json_error(
                LibraryReportsCommon::get_wp_notification("Введите название мероприятия")
            );

        $event_description = $_POST['eventDescription'];
        $post_content = $event_description;
        if (strlen($post_content) == 0)
            wp_send_json_error(
                LibraryReportsCommon::get_wp_notification("Введите описание мероприятия")
            );

        $thumbnailId = explode(',', $_POST['mainImageId']);
        $meta_input = [];
        if (
            count($thumbnailId) != 0 &&
            wp_get_attachment_image($thumbnailId[0], 'thumbnail')
        ) {
            $meta_input = ['_thumbnail_id' => $thumbnailId[0]];
        } else {
            wp_send_json_error(
                LibraryReportsCommon::get_wp_notification("Выберите главную фотографию")
            );
        }

        $restImages = explode(',', $_POST['restImagesIds']);
        array_unshift($restImages, $thumbnailId[0]);
        $image_urls = [];
        $image_ids = [];
        if (count($restImages) != 0) {
            $imagesHtml = '';
            foreach ($restImages as $img) {
                if (!wp_get_attachment_image($img)) continue;
                $previewImg = wp_get_attachment_image_url($img, 'medium');
                $fullImg = wp_get_attachment_image_url($img, 'full');
                $image_urls[] = $fullImg;
                $image_ids[] = (int) $img;
                $alt = $post_title;
                $imagesHtml .= sprintf(
                    self::GALLERY_IMAGE_HTML,
                    $fullImg,
                    $previewImg,
                    $alt,
                    $img
                );
            }

            if ($imagesHtml != '') {
                $rows = self::MAX_IMAGES_IN_GALLERY_ROW;
                if ($rows > count($restImages)) $rows = count($restImages);
                $imagesHtml = sprintf(
                    self::GALLERY_HTML,
                    $rows,
                    $imagesHtml
                );
                $post_content .= $imagesHtml;
            }
        }

        $publishers = array_filter(self::PUBLICATIONS, static fn($field) => ($_POST[$field] ?? '') === '1', ARRAY_FILTER_USE_KEY);
        $publication_errors = [];
        foreach ($publishers as $field => [, , $check_action]) {
            $connection = LibraryReportsSettings::check_saved_publication($check_action);
            if (is_wp_error($connection)) {
                $publication_errors[] = esc_html($connection->get_error_message());
                unset($publishers[$field]);
            }
        }
        $publication_title = ($_POST['includeMessengerTitle'] ?? '1') === '0' ? null : wp_unslash($post_title);
        $publication_description = wp_unslash($event_description);
        $publication_footer = '';
        if ($publishers && ($_POST['includePublicationFooter'] ?? '1') === '1') {
            $footer = $_POST['publicationFooter'] ?? null;
            $publication_footer = LibraryReportsSettings::sanitize_publication_footer(
                $footer === null ? LibraryReportsSettings::get_publication_footer() : wp_unslash($footer)
            );
        }
        $image_count = count($image_urls);
        $needs_max_gallery = isset($publishers['duplicateInMax']) && $image_count > LibraryReportsMax::MAX_ATTACHMENTS;

        $use_custom_description = ($_POST['useMessengerDescription'] ?? '') === '1';
        if ($publishers && $use_custom_description) {
            $custom_description = $_POST['messengerDescription'] ?? '';
            $publication_description = is_string($custom_description) ? wp_unslash($custom_description) : '';
            $plain_description = html_entity_decode(wp_strip_all_tags($publication_description), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (!preg_match('/[^\s\p{Z}]/u', $plain_description)) {
                self::messenger_description_error('Заполните поле «Описание для кросспостинга».');
            }
        }

        if (isset($publishers['duplicateInMax']) || isset($publishers['duplicateInTelegram'])) {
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
                    wp_send_json_error(LibraryReportsCommon::get_wp_notification(esc_html($validation->get_error_message())));
                }
                $limit = LibraryReportsMax::MAX_TEXT_LENGTH;
                $message = $use_custom_description
                    ? "Сократите «Описание для кросспостинга». Лимит публикации в мессенджерах — $limit символов с учётом заголовка и разметки."
                    : "Текст публикации в мессенджерах превышает $limit символов. Заполните более короткое «Описание для кросспостинга».";
                if ($publication_footer !== '') {
                    $message .= ' Можно также сократить или отключить текст в конце публикации.';
                }
                self::messenger_description_error($message);
            }
        }

        $optLibs = json_decode(get_option(LibraryReportsSettings::SETTINGS_OPT_LIBRARIES));
        $category = '1'; // без рубрики
        foreach ($optLibs as $lib) {
            if (
                $lib->id == $_POST['library']
                && category_exists((int)$lib->category)
            )
                $category = (int)$lib->category;
        }

        $post_data = [
            'post_title'    => $post_title,
            'post_content'  => $post_content,
            'post_type'     => 'post',
            'post_date'     => $post_date,
            'post_status'   => 'publish',
            'post_category' => [$category],
            'meta_input'    => $meta_input
        ];

        $result = wp_insert_post($post_data, true);
        if (is_wp_error($result) || !$result)
            wp_send_json_error(
                LibraryReportsCommon::get_wp_notification("Ошибка вставки записи")
            );
        $permalink = get_post_permalink($result);
        $link = esc_url($permalink);
        $notification = "Мероприятие добавлено. <a href='$link'>Посмотреть</a>";
        if ($publication_errors) {
            $notification .= '<br>' . implode('<br>', $publication_errors);
        }
        $publication_failed = $publication_errors !== [];

        foreach ($publishers as [$publisher, $channel]) {
            $is_vk = $publisher === LibraryReportsVk::class;
            $event_url = $permalink;
            if ($needs_max_gallery && $publisher === LibraryReportsMax::class
                && is_wp_error($publisher::prepare_event_text($publication_title, $publication_description, $image_count, $permalink, $publication_footer))) {
                $event_url = home_url('?p=' . $result);
            }

            $publication = $publisher::publish_event(
                $publication_title,
                $publication_description,
                $is_vk ? $image_ids : $image_urls,
                $event_url,
                $publication_footer
            );
            if (is_wp_error($publication)) {
                $publication_failed = true;
                $notification .= '<br>' . esc_html($publication->get_error_message());
                continue;
            }

            $notification .= $is_vk
                ? '<br>Мероприятие опубликовано на стене сообщества ВКонтакте.'
                : "<br>Мероприятие опубликовано в канале $channel.";
            if ($image_count > $publisher::MAX_ATTACHMENTS) {
                $notification .= sprintf(
                    '<br><strong>Внимание.</strong> В %s прикреплены первые %d фотографий. Остальные доступны в галерее на сайте.',
                    $channel,
                    $publisher::MAX_ATTACHMENTS
                );
            }
        }

        wp_send_json_success(
            LibraryReportsCommon::get_wp_notification($notification, $publication_failed)
        );
    }

    private static function messenger_description_error(string $message)
    {
        wp_send_json_error([
            'notice' => LibraryReportsCommon::get_wp_notification(esc_html($message)),
            'showMessengerDescription' => true
        ]);
    }

    public static function enqueue_styles_scripts()
    {
        LibraryReportsCommon::enqueue_description_editor_assets();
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
    add_action('wp_ajax_' . LibraryReportsAddEvent::GETIMAGE_ACTION, array('LibraryReportsAddEvent', 'ajax_get_image'));
    add_action('wp_ajax_' . LibraryReportsAddEvent::ADD_EVENT_ACTION, array('LibraryReportsAddEvent', 'ajax_add_event'));
    add_action('wp_ajax_' . LibraryReportsAddEvent::CHECK_PUBLICATION_ACTION, [LibraryReportsAddEvent::class, 'ajax_check_publication']);
}
