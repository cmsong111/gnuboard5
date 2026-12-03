<?php
if (!defined('_GNUBOARD_')) exit;

function g5_board_s3_is_shared($shared, $file)
{
    return $shared || (isset($file['bf_storage']) && $file['bf_storage'] === 'gnuboard_s3' && !empty($file['bf_file']));
}

function g5_board_s3_bucket()
{
    return getenv('G5_ATTACHMENT_S3_BUCKET') ?: '';
}

function g5_board_s3_client($public = false)
{
    static $clients = array();

    if (isset($clients[$public])) return $clients[$public];

    $autoload = getenv('G5_ATTACHMENT_S3_AUTOLOAD') ?: __DIR__.'/vendor/autoload.php';
    if (PHP_VERSION_ID < 80300 || !is_file($autoload) || !g5_board_s3_bucket()) {
        throw new RuntimeException('S3 설정 또는 AWS SDK가 준비되지 않았습니다.');
    }
    require_once $autoload;

    $endpoint = $public ? getenv('G5_ATTACHMENT_S3_PUBLIC_ENDPOINT') : false;
    $endpoint = $endpoint ?: getenv('G5_ATTACHMENT_S3_ENDPOINT');
    $settings = array(
        'version' => 'latest',
        'region' => getenv('G5_ATTACHMENT_S3_REGION') ?: 'us-east-1',
        'signature_version' => 'v4',
        'http' => array('connect_timeout' => 5, 'timeout' => 60),
    );
    if ($endpoint) {
        $settings['endpoint'] = $endpoint;
        $settings['use_path_style_endpoint'] = true;
    }
    $key = getenv('G5_ATTACHMENT_S3_ACCESS_KEY');
    $secret = getenv('G5_ATTACHMENT_S3_SECRET_KEY');
    if ($key || $secret) {
        if (!$key || !$secret) throw new RuntimeException('S3 자격 증명 설정을 확인해 주십시오.');
        $settings['credentials'] = array('key' => $key, 'secret' => $secret);
    }

    return $clients[$public] = new Aws\S3\S3Client($settings);
}

function g5_board_s3_object($relative_key)
{
    // 이전 첨부의 키에는 게시판 경로가 없을 수 있습니다.
    if (!preg_match('~\A(?:[a-zA-Z0-9_]{1,20}/)?[a-f0-9]{32}(?:\.[a-z0-9]{1,12})?\z~', $relative_key)) {
        throw new RuntimeException('S3 첨부파일 키가 올바르지 않습니다.');
    }
    return array('Bucket' => g5_board_s3_bucket(), 'Key' => G5_TABLE_PREFIX.'attachments/'.$relative_key);
}

function g5_board_s3_upload($stored, $tmp_file, $filename, $board)
{
    if ($stored !== null) return $stored;

    $bytes = g5_attachment_random_bytes();
    if ($bytes === false) return false;

    $relative_key = $board['bo_table'].'/'.bin2hex($bytes);
    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    if (preg_match('/\A[a-z0-9]{1,12}\z/D', $extension)) $relative_key .= '.'.$extension;

    try {
        g5_board_s3_client()->putObject(g5_board_s3_object($relative_key) + array(
            'SourceFile' => $tmp_file,
            'ContentType' => 'application/octet-stream',
            'IfNoneMatch' => '*',
        ));
        return array('file' => $relative_key, 'storage' => 'gnuboard_s3');
    } catch (Throwable $error) {
        error_log('[g5 board-s3] 업로드 실패: '.get_class($error));
        return false;
    }
}

function g5_board_s3_download_url($url, $file)
{
    if (!g5_board_s3_is_shared(false, $file)) return $url;

    try {
        $object = g5_board_s3_object($file['bf_file']);
        g5_board_s3_client()->headObject($object);
        $client = g5_board_s3_client(true);
        $filename = preg_replace('/[\x00-\x1f\x7f]/', '', $file['bf_source']);
        $command = $client->getCommand('GetObject', $object + array(
            'ResponseContentDisposition' => "attachment; filename*=UTF-8''".rawurlencode($filename),
            'ResponseContentType' => 'application/octet-stream',
            'ResponseCacheControl' => 'private, no-store',
        ));
        return (string)$client->createPresignedRequest($command, '+5 minutes')->getUri();
    } catch (Throwable $error) {
        error_log('[g5 board-s3] 다운로드 주소 생성 실패: '.get_class($error));
        return false;
    }
}

function g5_board_s3_image_url($url, $file, $size)
{
    if (!g5_board_s3_is_shared(false, $file)) return $url;
    if (!g5_board_s3_image_type($file)) return '';

    return G5_BBS_URL.'/attachment_image.php?'.http_build_query(array(
        'bo_table' => $file['bo_table'],
        'wr_id' => (int)$file['wr_id'],
        'no' => (int)$file['bf_no'],
    ) + $size, '', '&');
}

function g5_board_s3_image_type($file)
{
    $types = array(1 => 'image/gif', 2 => 'image/jpeg', 3 => 'image/png', 6 => 'image/bmp', 18 => 'image/webp');
    return $types[(int)$file['bf_type']] ?? '';
}

function g5_board_s3_send_image($file)
{
    if (!g5_board_s3_is_shared(false, $file)) return;

    $type = g5_board_s3_image_type($file);
    if (!$type) return;

    try {
        $object = g5_board_s3_object($file['bf_file']);
        $client = g5_board_s3_client();
        $width = min(1600, max(0, (int)($_GET['width'] ?? 0)));
        $height = min(1600, max(0, (int)($_GET['height'] ?? 0)));
        $pixels = (int)$file['bf_width'] * (int)$file['bf_height'];
        if ($width && $type !== 'image/bmp' && $pixels > 0 && $pixels <= 16000000 && (int)$file['bf_filesize'] <= 16000000) {
            $directory = sys_get_temp_dir().'/g5-attachment-'.bin2hex(random_bytes(16));
            if (!mkdir($directory, 0700)) throw new RuntimeException('썸네일 임시 디렉터리를 만들지 못했습니다.');

            try {
                $client->getObject($object + array('SaveAs' => $directory.'/image'));
                $actual = @getimagesize($directory.'/image');
                $thumbnail = $actual && $actual[0] * $actual[1] <= 16000000
                    ? thumbnail('image', $directory, $directory, $width, $height, true, !empty($_GET['crop']))
                    : '';
                g5_board_s3_image_headers($type);
                readfile($directory.'/'.($thumbnail ?: 'image'));
                return;
            } finally {
                foreach (glob($directory.'/*') as $path) unlink($path);
                rmdir($directory);
            }
        }

        $response = $client->getObject($object + array('@http' => array('stream' => true)));
        $body = $response['Body'];
        g5_board_s3_image_headers($type);
        while (!$body->eof()) echo $body->read(65536);
        $body->close();
    } catch (Throwable $error) {
        error_log('[g5 board-s3] 이미지 제공 실패: '.get_class($error));
    }
}

function g5_board_s3_image_headers($type)
{
    http_response_code(200);
    header('Content-Type: '.$type);
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; sandbox");
}

// 같은 객체를 참조하는 게시물 복사와 마지막 참조의 정리를 직렬화한다.
function g5_board_s3_with_lock($file, $operation)
{
    $name = 'g5s3:'.substr(hash('sha256', G5_TABLE_PREFIX.':'.$file['bf_file']), 0, 56);
    $result = sql_fetch("SELECT GET_LOCK('$name', 5) AS acquired", false);
    if (empty($result['acquired'])) return false;
    try {
        return $operation();
    } finally {
        sql_query("DO RELEASE_LOCK('$name')", false);
    }
}

function g5_board_s3_copy_record($result, $file, $insert)
{
    global $g5;
    if ($result !== null || !g5_board_s3_is_shared(false, $file)) return $result;

    return g5_board_s3_with_lock($file, function () use ($file, $insert, $g5) {
        $table = sql_real_escape_string($file['bo_table']);
        $name = sql_real_escape_string($file['bf_file']);
        $wr_id = (int)$file['wr_id'];
        $no = (int)$file['bf_no'];
        $source = sql_fetch("SELECT bf_no FROM {$g5['board_file_table']}
            WHERE bo_table = '$table' AND wr_id = $wr_id AND bf_no = $no
            AND bf_file = '$name' AND bf_storage = 'gnuboard_s3'", false);
        return isset($source['bf_no']) && $insert();
    });
}

function g5_board_s3_remove($file)
{
    global $g5;
    if (!g5_board_s3_is_shared(false, $file)) return;

    try {
        $removed = g5_board_s3_with_lock($file, function () use ($file, $g5) {
            $name = sql_real_escape_string($file['bf_file']);
            $result = sql_query("SELECT 1 FROM {$g5['board_file_table']}
                WHERE bf_file = '$name' AND bf_storage = 'gnuboard_s3' LIMIT 1", false);
            if (!$result) return false;
            if (!sql_fetch_array($result)) g5_board_s3_client()->deleteObject(g5_board_s3_object($file['bf_file']));
            return true;
        });
        if ($removed) return;
    } catch (Throwable $error) {
        error_log('[g5 board-s3] 객체 삭제 오류: '.get_class($error));
    }
    error_log('[g5 board-s3] 객체 정리 필요: '.$file['bf_file']);
}
