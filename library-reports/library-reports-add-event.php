<?php

class LibraryReportsAddEvent
{
    const EMOJI_EDITOR_PLUGIN = 'library_reports_emoji';
    const PAGE_NAME = 'library-reports-add-event';
    const GETIMAGE_ACTION = 'library_reports_get_image_action';
    const ADD_EVENT_ACTION = 'library_reports_add_event_action';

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

            #lr-emoji-dialog {
                color-scheme: only light;
                background-color: #fff;
                color: #1d2327;
                padding: 12px;
                border: 1px solid #c3c4c7;
                border-radius: 6px;
            }

            #lr-emoji-dialog emoji-picker {
                --width: min(340px, calc(100vw - 56px));
                --height: min(400px, calc(100vh - 100px));
            }

            #lr-emoji-dialog form {
                margin-top: 12px;
                text-align: right;
            }
        </style>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            <div id="lr_notifications"></div>
            <form action="<?php echo admin_url('admin.php'); ?>" method="post" id="library-reports-add-event-form">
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
                            <?php
                            wp_editor('', 'eventDescription', array(
                                'wpautop'       => 1,
                                'media_buttons' => 0,
                                'textarea_name' => 'eventDescription',
                                'textarea_rows' => 14,
                                'teeny'         => 0,
                                'dfw'           => 0,
                                'tinymce'       => array(
                                    'selector' => "#eventDescription",
                                    'resize'   => 'vertical',
                                    'menubar'  => false,
                                    'wpautop'  => true,
                                    'indent'   => false,
                                    'toolbar1' => 'undo, redo, formatselect, bold, italic, underline, strikethrough, removeformat, bullist, numlist, blockquote, hr, alignleft, aligncenter, alignright, link, unlink, ' . self::EMOJI_EDITOR_PLUGIN
                                ),
                                'quicktags'     => true,
                                'drag_drop_upload' => false
                            ));
                            ?>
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
                                <input type="checkbox" name="duplicateInMax" id="duplicateInMax" value="1" checked />
                                Дублировать мероприятие в канале MAX
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Публикация в Telegram</th>
                        <td>
                            <label for="duplicateInTelegram">
                                <input type="checkbox" name="duplicateInTelegram" id="duplicateInTelegram" value="1"
                                    <?php checked(LibraryReportsTelegram::is_configured()); ?> />
                                Дублировать мероприятие в канале Telegram
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Публикация ВКонтакте</th>
                        <td>
                            <label for="duplicateInVk">
                                <input type="checkbox" name="duplicateInVk" id="duplicateInVk" value="1"
                                    <?php checked(LibraryReportsVk::is_configured()); ?> />
                                Дублировать мероприятие на стене сообщества ВКонтакте
                            </label>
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
                </table>
                <input type="hidden" name="action" value="<?php echo self::ADD_EVENT_ACTION ?>" />
                <?php
                wp_nonce_field(self::ADD_EVENT_ACTION);
                submit_button('Добавить мероприятие', 'primary', 'addEventBtn');
                ?>
            </form>
            <dialog id="lr-emoji-dialog" aria-label="Выбор эмоджи"
                data-picker-url="<?php echo esc_url(plugins_url('vendor/emoji-picker-element/picker.js', __FILE__)); ?>">
                <p id="lr-emoji-status" role="status">Загрузка эмоджи…</p>
                <div id="lr-emoji-picker"></div>
                <form method="dialog">
                    <button class="button" autofocus>Закрыть</button>
                </form>
            </dialog>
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
        $publication_failed = false;
        $publication_title = ($_POST['includeMessengerTitle'] ?? '1') === '0' ? null : wp_unslash($post_title);
        $publishers = [
            'duplicateInMax' => [LibraryReportsMax::class, 'MAX'],
            'duplicateInTelegram' => [LibraryReportsTelegram::class, 'Telegram'],
            'duplicateInVk' => [LibraryReportsVk::class, 'ВКонтакте']
        ];

        foreach ($publishers as $field => [$publisher, $channel]) {
            if (($_POST[$field] ?? '') !== '1') {
                continue;
            }

            $is_vk = $publisher === LibraryReportsVk::class;
            $publication = $publisher::publish_event(
                $publication_title,
                wp_unslash($event_description),
                $is_vk ? $image_ids : $image_urls,
                $permalink
            );
            if (is_wp_error($publication)) {
                $publication_failed = true;
                $notification .= '<br>' . esc_html($publication->get_error_message());
                continue;
            }

            $notification .= $is_vk
                ? '<br>Мероприятие опубликовано на стене сообщества ВКонтакте.'
                : "<br>Мероприятие опубликовано в канале $channel.";
            if (count($image_urls) > $publisher::MAX_ATTACHMENTS) {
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

    public static function register_emoji_editor_plugin($plugins, $editor_id)
    {
        if ($editor_id === 'eventDescription') {
            $script = 'library-reports-emoji-editor.js';
            $plugins[self::EMOJI_EDITOR_PLUGIN] = add_query_arg(
                'ver',
                (string) filemtime(__DIR__ . '/' . $script),
                plugins_url($script, __FILE__)
            );
        }

        return $plugins;
    }

    public static function enqueue_styles_scripts()
    {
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
    add_filter('mce_external_plugins', array('LibraryReportsAddEvent', 'register_emoji_editor_plugin'), 10, 2);
}

if (wp_doing_ajax()) {
    add_action('wp_ajax_' . LibraryReportsAddEvent::GETIMAGE_ACTION, array('LibraryReportsAddEvent', 'ajax_get_image'));
    add_action('wp_ajax_' . LibraryReportsAddEvent::ADD_EVENT_ACTION, array('LibraryReportsAddEvent', 'ajax_add_event'));
}
