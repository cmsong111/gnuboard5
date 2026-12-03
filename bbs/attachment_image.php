<?php
include_once './_common.php';
include_once G5_LIB_PATH.'/thumbnail.lib.php';

http_response_code(404);
header('Cache-Control: private, no-store');
if (!g5_board_visible($board, true) || !g5_can_read_secret($board, $write)) exit;

$no = filter_input(INPUT_GET, 'no', FILTER_VALIDATE_INT, array('options' => array('min_range' => 0)));
if ($no === null || $no === false) exit;

$file = sql_fetch("SELECT * FROM {$g5['board_file_table']}
    WHERE bo_table = '$bo_table' AND wr_id = '".(int)$write['wr_id']."' AND bf_no = $no");
if (empty($file['bf_file'])) exit;

run_event('board_attachment_send_image', $file);
