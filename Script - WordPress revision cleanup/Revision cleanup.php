<?php
/**
 * Temporary admin-only cleanup helper for Breakdance page revisions.
 *
 * For Code Snippets, paste the contents after this opening PHP tag.
 * Targets only the four affected pages and keeps the newest 50 revisions.
 */

if (!defined('ABSPATH')) {
    exit;
}

function mamateyka_revision_cleanup_job_key(): string
{
    return 'mamateyka_revision_cleanup_all_pages_keep50_v2_' . get_current_user_id();
}

function mamateyka_revision_cleanup_ids(int $page_id): array
{
    return get_posts([
        'post_type' => 'revision',
        'post_status' => 'inherit',
        'post_parent' => $page_id,
        'posts_per_page' => -1,
        'fields' => 'ids',
        'orderby' => ['date' => 'DESC', 'ID' => 'DESC'],
        'no_found_rows' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ]);
}

function mamateyka_revision_cleanup_page_counts(): array
{
    global $wpdb;

    $sql = "
        SELECT
            p.ID,
            p.post_title,
            p.post_status,
            COUNT(r.ID) AS revision_count
        FROM {$wpdb->posts} AS p
        LEFT JOIN {$wpdb->posts} AS r
            ON r.post_parent = p.ID
            AND r.post_type = 'revision'
        WHERE p.post_type = 'page'
            AND p.post_status <> 'trash'
        GROUP BY p.ID, p.post_title, p.post_status
        ORDER BY revision_count DESC, p.post_title ASC, p.ID ASC
    ";

    $pages = $wpdb->get_results($sql, ARRAY_A);

    if ($wpdb->last_error !== '') {
        wp_send_json_error([
            'message' => 'Unable to count page revisions: ' . $wpdb->last_error,
        ]);
    }

    return $pages;
}

function mamateyka_revision_cleanup_ajax_guard(): void
{
    check_ajax_referer('mamateyka_revision_cleanup_keep50', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Administrator access required.']);
    }
}

add_action('admin_menu', function (): void {
    add_management_page(
        'Revision Cleanup',
        'Revision Cleanup',
        'manage_options',
        'mamateyka-revision-cleanup',
        'mamateyka_revision_cleanup_admin_page'
    );
});

add_action('wp_ajax_mamateyka_revision_cleanup_start', 'mamateyka_revision_cleanup_start');
add_action('wp_ajax_mamateyka_revision_cleanup_batch', 'mamateyka_revision_cleanup_batch');
add_action('wp_ajax_mamateyka_revision_cleanup_count_pages', 'mamateyka_revision_cleanup_count_pages');

function mamateyka_revision_cleanup_count_pages(): void
{
    mamateyka_revision_cleanup_ajax_guard();

    wp_send_json_success([
        'pages' => mamateyka_revision_cleanup_page_counts(),
    ]);
}

function mamateyka_revision_cleanup_start(): void
{
    mamateyka_revision_cleanup_ajax_guard();

    $job_key = mamateyka_revision_cleanup_job_key();
    $existing_plan = get_transient($job_key);

    if (is_array($existing_plan)) {
        wp_send_json_success([
            'plan' => $existing_plan,
            'resuming' => true,
        ]);
    }

    $page_counts = mamateyka_revision_cleanup_page_counts();
    $plan = [
        'pages' => [],
        'total_to_delete' => 0,
        'total_deleted' => 0,
        'completed' => false,
    ];

    foreach ($page_counts as $page) {
        $initial_count = (int) $page['revision_count'];
        if ($initial_count <= 50) {
            continue;
        }

        $plan['pages'][] = [
            'id' => (int) $page['ID'],
            'title' => (string) $page['post_title'],
            'status' => (string) $page['post_status'],
            'initial' => $initial_count,
            'current' => $initial_count,
            'keep' => 50,
            'deleted' => 0,
        ];

        $plan['total_to_delete'] += $initial_count - 50;
    }

    $plan['completed'] = $plan['total_to_delete'] === 0;
    set_transient($job_key, $plan, WEEK_IN_SECONDS);

    wp_send_json_success([
        'plan' => $plan,
        'resuming' => false,
    ]);
}

function mamateyka_revision_cleanup_batch(): void
{
    mamateyka_revision_cleanup_ajax_guard();

    $job_key = mamateyka_revision_cleanup_job_key();
    $plan = get_transient($job_key);

    if (!is_array($plan)) {
        wp_send_json_error([
            'message' => 'No cleanup plan found. Reload the tool to preview again.',
        ]);
    }

    if (!empty($plan['completed'])) {
        wp_send_json_success([
            'plan' => $plan,
            'done' => true,
        ]);
    }

    foreach ($plan['pages'] as $index => $page) {
        $revision_ids = mamateyka_revision_cleanup_ids((int) $page['id']);
        $current_count = count($revision_ids);
        $keep_count = (int) $page['keep'];

        $plan['pages'][$index]['current'] = $current_count;

        if ($current_count <= $keep_count) {
            continue;
        }

        $older_ids = array_slice($revision_ids, $keep_count);
        $batch_ids = array_slice(array_reverse($older_ids), 0, 10);

        if (!$batch_ids) {
            wp_send_json_error([
                'message' => 'Could not select revisions for page ID ' . (int) $page['id'],
                'plan' => $plan,
            ]);
        }

        $deleted = 0;
        $failed_ids = [];

        foreach ($batch_ids as $revision_id) {
            if (wp_delete_post_revision((int) $revision_id)) {
                $deleted++;
            } else {
                $failed_ids[] = (int) $revision_id;
            }
        }

        $plan['pages'][$index]['current'] = count(
            mamateyka_revision_cleanup_ids((int) $page['id'])
        );
        $plan['pages'][$index]['deleted'] += $deleted;

        $plan['total_deleted'] = 0;
        $done = true;

        foreach ($plan['pages'] as $item) {
            $plan['total_deleted'] += (int) $item['deleted'];

            if ((int) $item['current'] > (int) $item['keep']) {
                $done = false;
            }
        }

        $plan['completed'] = $done;
        set_transient($job_key, $plan, WEEK_IN_SECONDS);

        if ($failed_ids) {
            wp_send_json_error([
                'message' => 'Some revisions could not be deleted on page ID ' . (int) $page['id'],
                'failed_ids' => $failed_ids,
                'plan' => $plan,
            ]);
        }

        wp_send_json_success([
            'plan' => $plan,
            'done' => $done,
            'batch' => [
                'page_id' => (int) $page['id'],
                'title' => $page['title'],
                'deleted' => $deleted,
                'current' => $plan['pages'][$index]['current'],
                'keep' => $keep_count,
            ],
        ]);
    }

    $plan['completed'] = true;
    set_transient($job_key, $plan, WEEK_IN_SECONDS);

    wp_send_json_success([
        'plan' => $plan,
        'done' => true,
    ]);
}

function mamateyka_revision_cleanup_admin_page(): void
{
    if (!current_user_can('manage_options')) {
        wp_die('Administrator access required.');
    }

    $config = [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('mamateyka_revision_cleanup_keep50'),
    ];
    ?>
    <div class="wrap">
        <h1>Revision Cleanup</h1>
        <p>
            This tool checks all WordPress pages except those in the Trash. Posts
            and articles are excluded. It removes older revisions only from pages
            with more than 50, keeps the newest 50, and works in batches of 10.
        </p>
        <p>Back up the database before starting. Do not edit pages while cleanup runs.</p>

        <h2>All WordPress pages</h2>
        <p>This counts every page outside the Trash, including pages with zero revisions. Posts and articles are excluded.</p>
        <button type="button" class="button" id="mamateyka-rc-count-pages">
            Count all page revisions
        </button>
        <p id="mamateyka-rc-count-status"></p>
        <table class="widefat striped" id="mamateyka-rc-count-table" hidden>
            <thead>
                <tr>
                    <th>Page ID</th>
                    <th>Title</th>
                    <th>Status</th>
                    <th>Revisions</th>
                </tr>
            </thead>
            <tbody id="mamateyka-rc-count-body"></tbody>
        </table>

        <hr>

        <button type="button" class="button button-primary" id="mamateyka-rc-start">
            Preview and start cleanup
        </button>

        <p>
            <progress id="mamateyka-rc-progress" max="100" value="0" style="width: 100%;"></progress>
        </p>
        <p id="mamateyka-rc-status">No cleanup has started.</p>

        <table class="widefat striped">
            <thead>
                <tr>
                    <th>Page</th>
                    <th>Initial</th>
                    <th>Keep</th>
                    <th>Deleted</th>
                    <th>Current</th>
                </tr>
            </thead>
            <tbody id="mamateyka-rc-table"></tbody>
        </table>

        <pre id="mamateyka-rc-log" style="max-height: 300px; overflow: auto; margin-top: 1em;"></pre>
    </div>

    <script>
    (() => {
        const config = <?php echo wp_json_encode($config); ?>;
        const button = document.getElementById('mamateyka-rc-start');
        const table = document.getElementById('mamateyka-rc-table');
        const progress = document.getElementById('mamateyka-rc-progress');
        const status = document.getElementById('mamateyka-rc-status');
        const log = document.getElementById('mamateyka-rc-log');
        const countButton = document.getElementById('mamateyka-rc-count-pages');
        const countStatus = document.getElementById('mamateyka-rc-count-status');
        const countTable = document.getElementById('mamateyka-rc-count-table');
        const countBody = document.getElementById('mamateyka-rc-count-body');

        function writeLog(message) {
            log.textContent += message + '\n';
            log.scrollTop = log.scrollHeight;
        }

        function renderPlan(plan) {
            table.replaceChildren();

            for (const page of plan.pages) {
                const row = document.createElement('tr');
                const values = [
                    `${page.title} (ID ${page.id})`,
                    page.initial,
                    page.keep,
                    page.deleted,
                    page.current
                ];

                for (const value of values) {
                    const cell = document.createElement('td');
                    cell.textContent = String(value);
                    row.appendChild(cell);
                }

                table.appendChild(row);
            }

            const percent = plan.total_to_delete
                ? Math.min(100, Math.round(plan.total_deleted * 100 / plan.total_to_delete))
                : 100;

            progress.value = percent;
            status.textContent =
                `${plan.total_deleted} of ${plan.total_to_delete} revisions removed (${percent}%).`;
        }

        async function send(action) {
            const body = new URLSearchParams({
                action,
                nonce: config.nonce
            });

            const response = await fetch(config.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
                },
                body: body.toString()
            });

            let result;
            try {
                result = await response.json();
            } catch (error) {
                throw new Error(`Non-JSON response from server (HTTP ${response.status}).`);
            }

            if (!response.ok || !result.success) {
                const error = new Error(
                    result.data?.message || `Request failed (HTTP ${response.status}).`
                );
                error.plan = result.data?.plan;
                throw error;
            }

            return result.data;
        }

        countButton.addEventListener('click', async () => {
            countButton.disabled = true;
            countStatus.textContent = 'Counting revisions for WordPress pages...';

            try {
                const result = await send('mamateyka_revision_cleanup_count_pages');
                countBody.replaceChildren();

                for (const page of result.pages) {
                    const row = document.createElement('tr');
                    const values = [
                        page.ID,
                        page.post_title || '(untitled)',
                        page.post_status,
                        page.revision_count
                    ];

                    for (const value of values) {
                        const cell = document.createElement('td');
                        cell.textContent = String(value);
                        row.appendChild(cell);
                    }

                    countBody.appendChild(row);
                }

                countTable.hidden = false;
                countStatus.textContent = `Counted ${result.pages.length} WordPress pages.`;
            } catch (error) {
                countStatus.textContent = `Count failed: ${error.message}`;
            } finally {
                countButton.disabled = false;
            }
        });

        button.addEventListener('click', async () => {
            button.disabled = true;
            log.textContent = '';

            try {
                const start = await send('mamateyka_revision_cleanup_start');
                const plan = start.plan;
                renderPlan(plan);

                const summary = plan.pages.map(page =>
                    `${page.title}: ${page.initial} total, keep ${page.keep}, delete ${page.initial - page.keep}`
                ).join('\n');

                if (plan.completed) {
                    writeLog('No old revisions need removal.');
                    return;
                }

                if (!window.confirm(
                    `Proceed with this plan?\n\n${summary}\n\nThe newest 50 revisions per page will be kept.`
                )) {
                    writeLog('Cancelled. No revisions were deleted.');
                    return;
                }

                writeLog(start.resuming ? 'Resuming the existing cleanup plan.' : 'Cleanup started.');

                while (true) {
                    const result = await send('mamateyka_revision_cleanup_batch');
                    renderPlan(result.plan);

                    if (result.batch) {
                        const remaining = Math.max(0, result.batch.current - result.batch.keep);
                        writeLog(
                            `${result.batch.title} (ID ${result.batch.page_id}): `
                            + `deleted ${result.batch.deleted}; ${remaining} older revisions remain.`
                        );
                    }

                    if (result.done) {
                        writeLog('Cleanup complete. The newest 50 revisions remain on each page.');
                        break;
                    }

                    await new Promise(resolve => setTimeout(resolve, 150));
                }
            } catch (error) {
                if (error.plan) {
                    renderPlan(error.plan);
                }
                writeLog(`STOPPED: ${error.message}`);
                writeLog('Review the counts before resuming.');
            } finally {
                button.disabled = false;
            }
        });
    })();
    </script>
    <?php
}
