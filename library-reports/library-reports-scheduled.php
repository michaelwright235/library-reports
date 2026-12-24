<?php

class LibraryReportsScheduled
{
    const PAGE_NAME = 'library-reports-scheduled';
    const SEND_HOOK = 'library_reports_send_scheduled_telegram';
    const REMOVE_ACTION = 'library_reports_remove_scheduled_telegram';
    const RETRY_ACTION = 'library_reports_retry_scheduled_telegram';
    const QUEUE_META = '_library_reports_telegram_queue';

    public static function enqueue(int $post_id, int $scheduled_at, array $payload)
    {
        $state = [
            'status' => 'queued',
            'scheduled_at' => $scheduled_at,
            'attempt' => 0,
            'payload' => $payload
        ];
        if (!add_post_meta($post_id, self::QUEUE_META, wp_slash($state), true)) {
            return new WP_Error('telegram_queue_save_failed', 'Не удалось сохранить публикацию в очереди Telegram.');
        }

        if (!self::schedule($post_id, $scheduled_at)) {
            delete_post_meta($post_id, self::QUEUE_META, wp_slash($state));
            return new WP_Error('telegram_queue_schedule_failed', 'WordPress не смог запланировать отправку в Telegram.');
        }
        return true;
    }

    private static function schedule(int $post_id, int $scheduled_at): bool
    {
        $result = wp_schedule_single_event(max(time(), $scheduled_at), self::SEND_HOOK, [$post_id], true);
        return $result === true || wp_next_scheduled(self::SEND_HOOK, [$post_id]) !== false;
    }

    public static function send(int $post_id, bool $retry = false): void
    {
        $state = get_post_meta($post_id, self::QUEUE_META, true);
        if (($state['status'] ?? '') !== ($retry ? 'failed' : 'queued')) {
            return;
        }
        if ($state['scheduled_at'] > time()) {
            if (!$retry && !self::schedule($post_id, $state['scheduled_at'])) {
                self::mark_failed($post_id, $state, 'WordPress не смог запланировать отправку в Telegram.');
            }
            return;
        }

        // Claim the specific attempt before doing anything that can send a message.
        $sending = $state;
        $sending['status'] = 'sending';
        ++$sending['attempt'];
        unset($sending['error']);
        if (!update_post_meta($post_id, self::QUEUE_META, wp_slash($sending), $state)) {
            return;
        }

        $post = get_post($post_id);
        if ($post && $post->post_type === 'post' && $post->post_status === 'future') {
            check_and_publish_future_post($post);
            $post = get_post($post_id);
        }
        if (!$post || $post->post_type !== 'post' || $post->post_status !== 'publish') {
            self::mark_failed($post_id, $sending, 'Отправка ожидает публикации мероприятия на сайте.');
            return;
        }

        $result = LibraryReportsSettings::check_saved_publication(LibraryReportsSettings::TELEGRAM_CHECK_ACTION, true);
        if (!is_wp_error($result)) {
            $payload = $sending['payload'];
            $result = LibraryReportsTelegram::publish_event(
                $payload['title'],
                $payload['description'],
                $payload['images'],
                get_post_permalink($post_id),
                $payload['footer']
            );
        }

        if ($result === true) {
            delete_post_meta($post_id, self::QUEUE_META, wp_slash($sending));
        } else {
            $error = is_wp_error($result) ? $result->get_error_message() : 'Telegram не подтвердил отправку.';
            self::mark_failed($post_id, $sending, $error);
        }
    }

    private static function mark_failed(int $post_id, array $state, string $message): void
    {
        $failed = $state;
        $failed['status'] = 'failed';
        $failed['error'] = $message;
        update_post_meta($post_id, self::QUEUE_META, wp_slash($failed), $state);
    }

    public static function page_url(): string
    {
        return add_query_arg('page', self::PAGE_NAME, admin_url('admin.php'));
    }

    public static function create_menu(): void
    {
        add_submenu_page(
            LibraryReportsFrontend::PAGE_NAME,
            'Отложенные публикации',
            'Отложенные публикации',
            'edit_posts',
            self::PAGE_NAME,
            [self::class, 'draw_page']
        );
    }

    public static function draw_page(): void
    {
        if (!current_user_can('edit_posts')) {
            wp_die('У вас нет доступа к очереди публикаций.', '', ['response' => 403]);
        }
        $page = max(1, (int) ($_GET['paged'] ?? 1));
        $args = [
            'post_type' => 'post',
            'post_status' => ['future', 'publish', 'draft', 'pending'],
            'meta_key' => self::QUEUE_META,
            'orderby' => ['date' => 'ASC', 'ID' => 'ASC'],
            'posts_per_page' => 30,
            'paged' => $page,
            'ignore_sticky_posts' => true
        ];
        if (!current_user_can('edit_others_posts')) {
            $args['author'] = get_current_user_id();
        }
        $queue = new WP_Query($args);
?>
        <div class="wrap">
            <h1>Отложенные публикации</h1>
            <?php if (($_GET['removed'] ?? '') === '1') { ?>
                <div class="notice notice-success is-dismissible"><p>Публикация удалена из очереди Telegram.</p></div>
            <?php } elseif (($_GET['removed'] ?? '') === '0') { ?>
                <div class="notice notice-warning"><p>Не удалось удалить публикацию. Проверьте текущий статус отправки.</p></div>
            <?php } ?>
            <p>Очередь Telegram. После подтверждения отправки публикация исчезает из списка.</p>
            <?php if (!$queue->posts) { ?>
                <p>В очереди Telegram нет публикаций.</p>
            <?php } else { ?>
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th scope="col">Мероприятие</th>
                            <th scope="col">Время отправки (<?php echo esc_html(wp_timezone_string()); ?>)</th>
                            <th scope="col">Статус</th>
                            <th scope="col">Действия</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($queue->posts as $post) {
                            $job = get_post_meta($post->ID, self::QUEUE_META, true);
                            if (!$job) {
                                continue; // Delivery may have completed while loading the page.
                            }
                            $status = match ($job['status']) {
                                'sending' => 'Отправляется',
                                'failed' => 'Ошибка отправки',
                                default => 'Ожидает отправки'
                            };
                            $edit_link = get_edit_post_link($post->ID, 'raw');
                        ?>
                            <tr>
                                <td>
                                    <?php if ($edit_link) { ?>
                                        <a href="<?php echo esc_url($edit_link); ?>"><?php echo esc_html(get_the_title($post)); ?></a>
                                    <?php } else {
                                        echo esc_html(get_the_title($post));
                                    } ?>
                                </td>
                                <td><?php echo esc_html(wp_date('d.m.Y H:i', $job['scheduled_at'])); ?></td>
                                <td>
                                    <?php echo esc_html($status); ?>
                                    <?php if ($job['status'] === 'failed') { ?>
                                        <p><?php echo esc_html($job['error']); ?></p>
                                    <?php } ?>
                                </td>
                                <td>
                                    <?php if ($job['status'] === 'failed' && $job['scheduled_at'] <= time()) { ?>
                                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                            <input type="hidden" name="action" value="<?php echo esc_attr(self::RETRY_ACTION); ?>">
                                            <input type="hidden" name="post_id" value="<?php echo esc_attr($post->ID); ?>">
                                            <?php wp_nonce_field(self::RETRY_ACTION . '_' . $post->ID, '_wpnonce', false); ?>
                                            <button type="submit" class="button">Попробовать ещё раз</button>
                                        </form>
                                    <?php } ?>
                                    <?php if (in_array($job['status'], ['queued', 'failed'], true)) { ?>
                                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                                            onsubmit="return confirm('Удалить публикацию из очереди Telegram? Запись мероприятия на сайте сохранится.');">
                                            <input type="hidden" name="action" value="<?php echo esc_attr(self::REMOVE_ACTION); ?>">
                                            <input type="hidden" name="post_id" value="<?php echo esc_attr($post->ID); ?>">
                                            <?php wp_nonce_field(self::REMOVE_ACTION . '_' . $post->ID, '_wpnonce', false); ?>
                                            <button type="submit" class="button-link-delete">Удалить из очереди</button>
                                        </form>
                                    <?php } ?>
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
                <?php echo wp_kses_post(paginate_links([
                    'base' => self::page_url() . '&paged=%#%',
                    'format' => '',
                    'current' => $page,
                    'total' => $queue->max_num_pages
                ]) ?? ''); ?>
            <?php } ?>
        </div>
<?php
    }

    private static function checked_post_id(string $action): int
    {
        $post_id = filter_var($_POST['post_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $post = $post_id ? get_post($post_id) : null;
        if (!current_user_can('edit_posts') || !$post || $post->post_type !== 'post'
            || ((int) $post->post_author !== get_current_user_id() && !current_user_can('edit_post', $post_id))) {
            wp_die('Нет доступа к публикации этого мероприятия.', '', ['response' => 403]);
        }
        check_admin_referer($action . '_' . $post_id);
        return $post_id;
    }

    public static function remove(): void
    {
        $post_id = self::checked_post_id(self::REMOVE_ACTION);
        $state = get_post_meta($post_id, self::QUEUE_META, true);
        $removed = in_array($state['status'] ?? '', ['queued', 'failed'], true)
            && delete_post_meta($post_id, self::QUEUE_META, wp_slash($state));
        if ($removed) {
            wp_clear_scheduled_hook(self::SEND_HOOK, [$post_id]);
        }
        wp_safe_redirect(add_query_arg('removed', (int) $removed, self::page_url()), 303);
        exit;
    }

    public static function retry(): void
    {
        $post_id = self::checked_post_id(self::RETRY_ACTION);
        self::send($post_id, true);
        wp_safe_redirect(self::page_url(), 303);
        exit;
    }
}

add_action('admin_menu', [LibraryReportsScheduled::class, 'create_menu']);
add_action(LibraryReportsScheduled::SEND_HOOK, [LibraryReportsScheduled::class, 'send']);
add_action('admin_post_' . LibraryReportsScheduled::RETRY_ACTION, [LibraryReportsScheduled::class, 'retry']);
add_action('admin_post_' . LibraryReportsScheduled::REMOVE_ACTION, [LibraryReportsScheduled::class, 'remove']);
