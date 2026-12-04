
<?php

define('VDP_TEST_ROOT', __DIR__);

function vdp_test(
    string $name,
    callable $callback,
    string $passDetail = 'Điều kiện kiểm tra được đáp ứng.',
    string $failDetail = 'Không tìm thấy điều kiện mong đợi.'
): array {
    try {
        $result = $callback();

        if (is_array($result)) {
            $passed = (bool)($result['passed'] ?? false);
            $detail = (string)($result['detail'] ?? '');
        } else {
            $passed = (bool)$result;
            $detail = '';
        }

        return [
            'name' => $name,
            'status' => $passed ? 'PASS' : 'FAIL',
            'detail' => $detail !== ''
                ? $detail
                : ($passed ? $passDetail : $failDetail),
        ];

    } catch (Throwable $e) {
        return [
            'name' => $name,
            'status' => 'FAIL',
            'detail' => $e->getMessage(),
        ];
    }
}

function vdp_has(string $relativeFile, string $pattern): bool
{
    $path = VDP_TEST_ROOT
        . DIRECTORY_SEPARATOR
        . ltrim($relativeFile, '/\\');

    if (!is_file($path) || !is_readable($path)) {
        return false;
    }

    $source = file_get_contents($path);

    if ($source === false) {
        return false;
    }

    $delimiter = '~';

    $escapedPattern = str_replace(
        $delimiter,
        '\\' . $delimiter,
        $pattern
    );

    return preg_match(
        $delimiter . $escapedPattern . $delimiter . 'is',
        $source
    ) === 1;
}

function vdp_db(): ?mysqli
{
    static $db = null;
    static $attempted = false;

    if ($attempted) {
        return $db;
    }

    $attempted = true;

    $config = VDP_TEST_ROOT . '/config/db.php';

    if (!is_file($config)) {
        return null;
    }

    try {
        require $config;

        if (
            isset($conn)
            && $conn instanceof mysqli
            && !$conn->connect_error
        ) {
            $db = $conn;
        }

    } catch (Throwable $e) {
        error_log('VDP test DB: ' . $e->getMessage());
    }

    return $db;
}

function vdp_table(string $table): bool
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
        return false;
    }

    $db = vdp_db();

    if (!$db) {
        return false;
    }

    $stmt = $db->prepare(
        'SELECT COUNT(*)
         FROM information_schema.tables
         WHERE table_schema = DATABASE()
         AND table_name = ?'
    );

    if (!$stmt) {
        return false;
    }

    $stmt->bind_param('s', $table);

    if (!$stmt->execute()) {
        $stmt->close();
        return false;
    }

    $stmt->bind_result($count);
    $stmt->fetch();
    $stmt->close();

    return $count > 0;
}

function vdp_source_test(
    string $name,
    string $file,
    string $pattern,
    string $passDetail,
    string $failDetail
): array {
    return vdp_test(
        $name,
        function () use (
            $file,
            $pattern,
            $passDetail,
            $failDetail
        ) {
            $ok = vdp_has($file, $pattern);

            return [
                'passed' => $ok,
                'detail' => $ok ? $passDetail : $failDetail,
            ];
        }
    );
}

function vdp_table_test(
    string $name,
    string $table,
    string $passDetail,
    string $failDetail
): array {
    return vdp_test(
        $name,
        function () use (
            $table,
            $passDetail,
            $failDetail
        ) {
            $ok = vdp_table($table);

            return [
                'passed' => $ok,
                'detail' => $ok ? $passDetail : $failDetail,
            ];
        }
    );
}

function vdp_render(string $title, array $tests): void
{
    $total = count($tests);

    $passed = count(array_filter(
        $tests,
        fn($t) => ($t['status'] ?? '') === 'PASS'
    ));

    $failed = count(array_filter(
        $tests,
        fn($t) => ($t['status'] ?? '') === 'FAIL'
    ));

    $rate = $total > 0
        ? round(($passed / $total) * 100, 2)
        : 0;

    header('Content-Type: text/html; charset=utf-8');

    ?>
    <!DOCTYPE html>
    <html lang="vi">

    <head>
        <meta charset="utf-8">

        <meta
            name="viewport"
            content="width=device-width, initial-scale=1"
        >

        <title>
            <?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?>
        </title>

        <style>
            * {
                box-sizing: border-box;
            }

            body {
                font-family: Arial, sans-serif;
                background: #f4f6f9;
                color: #202938;
                margin: 0;
                padding: 28px;
            }

            .wrap {
                max-width: 1200px;
                margin: auto;
                background: #fff;
                padding: 24px;
                border-radius: 12px;
                box-shadow: 0 3px 18px #00000012;
            }

            h1 {
                font-size: 23px;
                margin: 0 0 20px;
            }

            .summary {
                display: flex;
                gap: 12px;
                flex-wrap: wrap;
                margin-bottom: 24px;
            }

            .card {
                flex: 1;
                padding: 16px 20px;
                border-radius: 8px;
                background: #f1f5f9;
                min-width: 120px;
            }

            .card b {
                display: block;
                font-size: 26px;
                margin-bottom: 6px;
            }

            table {
                width: 100%;
                border-collapse: collapse;
            }

            th,
            td {
                border: 1px solid #d9dee7;
                padding: 12px;
                text-align: left;
                vertical-align: middle;
                line-height: 1.5;
            }

            th {
                background: #eef2f7;
            }

            tbody tr:nth-child(even) {
                background: #f8fafc;
            }

            .PASS {
                color: #087443;
                font-weight: bold;
            }

            .FAIL {
                color: #b42318;
                font-weight: bold;
            }

            .center {
                text-align: center;
            }
        </style>
    </head>

    <body>

        <main class="wrap">

            <h1>
                <?= htmlspecialchars(
                    $title,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>
            </h1>

            <section class="summary">

                <div class="card">
                    <b><?= $total ?></b>
                    Tổng Test Case
                </div>

                <div class="card">
                    <b class="PASS"><?= $passed ?></b>
                    PASS
                </div>

                <div class="card">
                    <b class="FAIL"><?= $failed ?></b>
                    FAIL
                </div>

                <div class="card">
                    <b><?= $rate ?>%</b>
                    Tỷ lệ PASS
                </div>

            </section>

            <table>

                <thead>
                    <tr>
                        <th style="width:60px">STT</th>
                        <th>Test Case</th>
                        <th style="width:120px">Trạng thái</th>
                        <th>Chi tiết</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($tests as $i => $test): ?>

                        <?php
                        $name = htmlspecialchars(
                            (string)($test['name'] ?? ''),
                            ENT_QUOTES,
                            'UTF-8'
                        );

                        $status = htmlspecialchars(
                            (string)($test['status'] ?? ''),
                            ENT_QUOTES,
                            'UTF-8'
                        );

                        $detail = htmlspecialchars(
                            (string)($test['detail'] ?? ''),
                            ENT_QUOTES,
                            'UTF-8'
                        );
                        ?>

                        <tr>
                            <td class="center">
                                <?= $i + 1 ?>
                            </td>

                            <td>
                                <?= $name ?>
                            </td>

                            <td class="center <?= $status ?>">
                                <?= $status ?>
                            </td>

                            <td>
                                <?= $detail ?>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </main>

    </body>

    </html>

    <?php
}
