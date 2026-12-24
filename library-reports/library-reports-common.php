<?php

/**
 * Перечисление типов полей отчета
 */
enum ReportFieldType
{
    /**
     * Отображается только название поля слева в таблице (заглушка)
     */
    case FieldNameOnly;
    /**
     * Отображается только значение поля справа в таблице (заглушка)
     */
    case FieldValueOnly;
    /**
     * Числовое поле: type="text" autocomplete="off" inputmode="numeric"
     */
    case Numeric;
    /**
     * Поле для ввода даты через DatePicker (jQuery)
     */
    case Date;
    /**
     * Список библиотек
     */
    case Library;
}

/**
 * Класс для одного поля отчета
 */
class ReportField
{
    private string $name, $desc;
    private ReportFieldType $type;

    public function __construct(string $name, string $desc, ReportFieldType $type)
    {
        $this->name = $name;
        $this->desc = $desc;
        $this->type = $type;
    }

    /**
     * Создает \<label\> для текущего поля
     *
     * @return string
     */
    private function get_label(): string
    {
        return sprintf('<label for="%s">%s</label>', $this->name, $this->desc);
    }

    /**
     * Создает числовое поле inputmode="numeric"
     *
     * @return string
     */
    private function get_numeric_input(): string
    {
        return sprintf('<input type="text" autocomplete="off" inputmode="numeric" name="%1$s" id="%1$s">', $this->name);
    }

    /**
     * Создает поле ввода даты через DatePicker jQuery
     *
     * @return string
     */
    private function get_date_input(): string
    {
        return sprintf('<input type="text" autocomplete="off" id="datepicker" readonly name="%s">', $this->name);
    }

    /**
     * Смотрите LibraryReportsCommon::create_library_select_input
     *
     * @return string
     */
    private function get_library_select_input(): string
    {
        return LibraryReportsCommon::create_library_select_input($this->name);
    }

    /**
     * Возвращает название поля в виде \<label\>.
     * В случае FieldNameOnly выводится $desc, FieldValueOnly - пустая строка.
     *
     * @return string
     */
    public function get_field_name(): string
    {
        if ($this->type == ReportFieldType::FieldNameOnly)
            return $this->desc;
        if ($this->type == ReportFieldType::FieldValueOnly)
            return '';
        return self::get_label();
    }

    /**
     * Возвращает \<input\> в соответствие с указанным типом поля.
     * В случае FieldNameOnly - пустая строка, FieldValueOnly - $desc, 
     *
     * @return string
     */
    public function get_field_value(): string
    {
        $html = '';
        switch ($this->type) {
            case ReportFieldType::Numeric:
                $html = self::get_numeric_input();
                break;
            case ReportFieldType::Library:
                $html = self::get_library_select_input();
                break;
            case ReportFieldType::Date:
                $html = self::get_date_input();
                break;
            case ReportFieldType::FieldValueOnly:
                $html = $this->desc;
                break;
        }
        return $html;
    }

    public static function array_to_fields(array $arr): array
    {
        $fields = [];
        foreach ($arr as $f) {
            array_push($fields, new self($f[0], $f[1], $f[2]));
        }
        return $fields;
    }
}

/**
 * Класс общих для других функций и констант
 */
class LibraryReportsCommon
{
    const EMOJI_EDITOR_PLUGIN = 'library_reports_emoji';
    const APPLE_EMOJI_CSS = 'apple-emoji/AppleColorEmoji.css';

    /**
     * @var array<string,string,ReportFieldType> Поля отчета в формате [$name, $description, $type : ReportFieldType].
     */
    const FIELDS = [
        ['library', 'Библиотека', ReportFieldType::Library],
        ['date', 'Дата', ReportFieldType::Date],
        ['tBookPeople', 'Число посещений для получения библиотечно-информационных услуг', ReportFieldType::Numeric],
        ['booksOut14', 'Количество выданной литературы для людей до 14 лет включительно', ReportFieldType::Numeric],
        ['booksOut1530', 'Количество выданной литературы для людей 15-30 лет включительно', ReportFieldType::Numeric],
        ['booksOut30', 'Количество выданной литературы для людей старше 30 лет', ReportFieldType::Numeric],
        ['', '<h2>Мероприятия в стационаре</h2>', ReportFieldType::FieldNameOnly],
        ['tEvntInFor14', 'Количество мероприятий в стационаре для людей до 14 лет включительно', ReportFieldType::Numeric],
        ['tEvntInFor1530', 'Количество мероприятий в стационаре для людей 15-30 лет включительно', ReportFieldType::Numeric],
        ['tEvntInFor30', 'Количество мероприятий в стационаре для людей старше 30 лет', ReportFieldType::Numeric],
        ['tPplInFree', 'Посетили мероприятия в стационаре бесплатно', ReportFieldType::Numeric],
        ['tPplInPaid', 'Посетили мероприятия в стационаре платно', ReportFieldType::Numeric],
        ['tPplInElder', 'Количество пенсионеров, посетивших любые мероприятия', ReportFieldType::Numeric],
        ['', '<h2>Мероприятия вне стационара</h2>', ReportFieldType::FieldNameOnly],
        //['tEvntOutFor14', 'Количество мероприятий вне стационара для людей до 14 лет включительно', ReportFieldType::Numeric],
        //['tEvntOutFor1530', 'Количество мероприятий вне стационара для людей 15-30 лет включительно', ReportFieldType::Numeric],
        //['tEvntOutFor30', 'Количество мероприятий вне стационара для людей старше 30 лет', ReportFieldType::Numeric],
        ['tPplOut', 'Количество мероприятий вне стационара', ReportFieldType::Numeric],
        ['tPplOutFree', 'Посетили мероприятия вне стационара бесплатно', ReportFieldType::Numeric],
        ['tPplOutPaid', 'Посетили мероприятия вне стационара платно', ReportFieldType::Numeric],
        ['', '<h2>Зарегистрированные пользователи</h2>', ReportFieldType::FieldNameOnly],
        ['regs14', 'Зарегистрированные пользователи с соглашениями до 14 лет включительно', ReportFieldType::Numeric],
        ['regs1530', 'Зарегистрированные пользователи с соглашениями 15-30 лет включительно', ReportFieldType::Numeric],
        ['regs30', 'Зарегистрированные пользователи с соглашениями старше 30 лет', ReportFieldType::Numeric],
    ];

    /**
     * Возвращает все поля, кроме пустых заглушек, полей даты и библиотеки.
     *
     * @return array<string,string,ReportFieldType>
     */
    public static function get_valueble_fields(): array
    {
        $fields = [];
        foreach (self::FIELDS as $f) {
            if ($f[0] == '' || $f[0] == 'date' || $f[0] == 'library')
                continue;
            array_push($fields, $f);
        }
        return $fields;
    }

    /**
     * Получение всех доступных библиотек для текущего пользователя
     *
     * @return array Массив с объектами библиотек. Объект содержит поля id, name, rights.
     */
    public static function get_available_libraries(): array
    {
        $optLibs = json_decode(get_option(LibraryReportsSettings::SETTINGS_OPT_LIBRARIES));
        if (current_user_can('manage_options')) {
            return $optLibs; // Разрешаем админам все :)
        }
        $currentUserId = get_current_user_id();
        $availableLibraries = [];
        foreach ($optLibs as $lib) {
            $rights = explode(',', $lib->rights);
            if (!in_array($currentUserId, $rights)) continue;
            $availableLibraries[] = $lib;
        }
        return $availableLibraries;
    }

    /**
     * Доступна ли библиотека для текущего пользователя
     *
     * @param string $id ID библиотеки
     * @return boolean
     */
    public static function is_library_available(string $id): bool
    {
        $availableLibraries = self::get_available_libraries();
        foreach ($availableLibraries as $lib) {
            if ($id === $lib->id) return true;
        }
        return false;
    }

    /**
     * Создать HTML-элемент \<select\> со всеми доступными для текущего
     * пользователя библиотеками
     *
     * @param string $inputName Тег name для элемента
     * @return string HTML-код
     */
    public static function create_library_select_input(string $inputName): string
    {
        $availableLibraries = self::get_available_libraries();
        $selectHtml = sprintf('<select name="%1$s" id="%1$s">', $inputName);
        foreach ($availableLibraries as $lib) {
            $selectHtml .= sprintf('<option value="%s">%s</option>', $lib->id, $lib->name);
        }
        $selectHtml .= '</select>';
        return $selectHtml;
    }

    /**
     * Получение массива дат, для которых уже был отправлен отчет
     *
     * @param integer $daysAgo На сколько дней искать назад 
     * @return array
     */
    public static function get_completed_reports(int $daysAgo): array
    {
        $completed_reports = [];
        $availableLibraries = self::get_available_libraries();
        foreach ($availableLibraries as $lib) {
            $dateTo = new DateTime('now');
            $dateFrom = new DateTime('now');
            $dateFrom->modify("-$daysAgo day");
            $completed_reports[$lib->id] = LibraryReportsDb::get_reports_between_dates(
                $lib->id,
                $dateFrom->format('Y-m-d'),
                $dateTo->format('Y-m-d'),
            );
        }
        return $completed_reports;
    }

    public static function get_all_completed_reports()
    {
        $completed_reports = [];
        $availableLibraries = self::get_available_libraries();
        foreach ($availableLibraries as $lib) {
            $completed_reports[$lib->id] = LibraryReportsDb::get_all_library_reports_dates($lib->id);
        }
        return $completed_reports;
    }

    /**
     * Отправляет на e-mail пользователя отправленный отчет
     *
     * @param array $report
     * @return void
     */
    public static function sendReportViaMail($report)
    {
        if (current_user_can('manage_options')) {
            return;
        }
        $content = '';

        $libId = $report['library'];
        $optLibs = json_decode(get_option(LibraryReportsSettings::SETTINGS_OPT_LIBRARIES));
        $libName = '';
        foreach ($optLibs as $lib) {
            if ($lib->id == $libId) $libName = $lib->name;
        }
        $content .= "<h2>$libName</h2>";
        $content .= "<h3>Дата: " . $report['date'] . "</h3>";
        $content .= '<table border="1" bordercolor="#858585" cellspacing="0">';

        $fields = [];
        foreach (LibraryReportsCommon::get_valueble_fields() as $f) {
            $fields[$f[0]] = $report[$f[0]];
        }
        foreach ($fields as $f => $v) {
            $fname = '';
            // Поиск названия поля
            foreach (LibraryReportsCommon::FIELDS as $a) {
                if ($a[0] == $f) {
                    $fname = $a[1];
                }
            }
            $content .= "<tr>";
            $content .= '<th style="text-align:left;">' . $fname . "</th>";
            $content .= '<td style="text-align:left;">' . $v . '</td>';
            $content .= "</tr>";
        }
        $content .= "</table>";

        $email = wp_get_current_user()->user_email;
        $subject = 'Отчет за ' . $report['date'];

        add_filter('wp_mail_content_type', function ($content_type) {
            return "text/html";
        });

        wp_mail($email, $subject, $content);
    }

    public static function render_description_editor(string $id, string $content = '', bool $defer_init = false)
    {
        $emoji_style = '';
        if (is_readable(__DIR__ . '/' . self::APPLE_EMOJI_CSS)) {
            $url = esc_url_raw(plugins_url(self::APPLE_EMOJI_CSS, __FILE__));
            $emoji_style = "@import url('$url'); body { font-family: Georgia, 'Times New Roman', 'LR Apple Emoji', serif; }";
        }
        wp_editor($content, $id, [
            'wpautop' => true,
            'media_buttons' => false,
            'textarea_rows' => 14,
            'editor_height' => in_array($id, ['publicationFooter', LibraryReportsSettings::SETTINGS_OPT_PUBLICATION_FOOTER], true) ? 140 : 0,
            'editor_class' => 'lr-description-editor',
            'tinymce' => [
                'selector' => '#' . $id,
                'content_style' => $emoji_style,
                'wp_skip_init' => $defer_init,
                'resize' => 'vertical',
                'menubar' => false,
                'wpautop' => true,
                'indent' => false,
                'toolbar1' => 'undo, redo, formatselect, bold, italic, underline, strikethrough, removeformat, bullist, numlist, blockquote, hr, alignleft, aligncenter, alignright, link, unlink, ' . self::EMOJI_EDITOR_PLUGIN
            ],
            'quicktags' => true,
            'drag_drop_upload' => false
        ]);
    }

    public static function render_emoji_picker()
    {
    ?>
        <dialog id="lr-emoji-dialog" aria-label="Выбор эмоджи"
                <?php if (is_readable(__DIR__ . '/' . self::APPLE_EMOJI_CSS)) : ?>
                    data-emoji-version="17"
                <?php endif; ?>
            data-picker-url="<?php echo esc_url(plugins_url('vendor/emoji-picker-element/picker.js', __FILE__)); ?>">
            <p id="lr-emoji-status" role="status">Загрузка эмоджи…</p>
            <div id="lr-emoji-picker"></div>
            <form method="dialog">
                <button class="button" autofocus>Закрыть</button>
            </form>
        </dialog>
    <?php
    }

    public static function enqueue_description_editor_assets()
    {
        if (is_readable(__DIR__ . '/' . self::APPLE_EMOJI_CSS)) {
            wp_enqueue_style(
                'library-reports-apple-emoji',
                plugins_url(self::APPLE_EMOJI_CSS, __FILE__),
                [],
                (string) filemtime(__DIR__ . '/' . self::APPLE_EMOJI_CSS)
            );
        }
        wp_enqueue_style(
            'library-reports-style',
            plugins_url('library-reports-styles.css', __FILE__),
            [],
            (string) filemtime(__DIR__ . '/library-reports-styles.css')
        );
        $script = 'library-reports-emoji-picker.js';
        wp_enqueue_script(
            'library-reports-emoji-picker',
            plugins_url($script, __FILE__),
            ['quicktags'],
            (string) filemtime(__DIR__ . '/' . $script),
            true
        );
        add_filter('mce_external_plugins', [self::class, 'register_emoji_editor_plugin'], 10, 2);
    }

    public static function register_emoji_editor_plugin(array $plugins, string $editor_id): array
    {
        if (in_array($editor_id, ['eventDescription', 'messengerDescription', 'publicationFooter', LibraryReportsSettings::SETTINGS_OPT_PUBLICATION_FOOTER], true)) {
            $script = 'library-reports-emoji-editor.js';
            $plugins[self::EMOJI_EDITOR_PLUGIN] = add_query_arg(
                'ver',
                (string) filemtime(__DIR__ . '/' . $script),
                plugins_url($script, __FILE__)
            );
        }
        return $plugins;
    }

    public static function format_publication_description(string $description, array $extra_tags = []): string
    {
        $description = preg_replace('~<br\b[^>]*>~i', "\n", $description);
        $description = preg_replace('~</(?:p|div|blockquote|h[1-6])\s*>~i', "$0\n", $description);
        $tags = array_fill_keys(array_merge([
            'b', 'strong', 'i', 'em', 'u', 'ins', 's', 'del', 'code', 'pre', 'blockquote', 'ul', 'ol', 'li'
        ], $extra_tags), []);
        $tags['a'] = ['href' => true];

        $description = wp_kses($description, $tags, ['http', 'https']);

        return trim(self::format_lists($description));
    }

    public static function append_publication_footer(string $text, string $footer): string
    {
        if ($footer === '') {
            return $text;
        }
        $text = rtrim($text);
        return $text === '' ? $footer : $text . "\n\n" . $footer;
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

    /**
     * Возвращает HTML версию уведомления WordPress
     *
     * @param string $text Текст для вывода
     * @param boolean $isError Если ошибка, то будет красное уведомление, если нет - зеленое
     * @return string HTML уведомления
     */
    public static function get_wp_notification(string $text, bool $isError = true): string
    {
        ob_start();
        $type = $isError ? 'error' : 'updated';
        add_settings_error('library_reports_messages', 'library_reports_message', $text, $type);
        settings_errors('library_reports_messages');
        $contents = ob_get_contents();
        ob_end_clean();
        return $contents;
    }
}
