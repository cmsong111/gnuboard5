<?php
if (!defined('_GNUBOARD_')) exit;

include_once G5_PLUGIN_PATH.'/board-s3/storage.php';

add_replace('store_board_attachment', 'g5_board_s3_upload', G5_HOOK_DEFAULT_PRIORITY, 4);
add_replace('board_attachment_download_url', 'g5_board_s3_download_url', G5_HOOK_DEFAULT_PRIORITY, 2);
add_replace('board_attachment_image_url', 'g5_board_s3_image_url', G5_HOOK_DEFAULT_PRIORITY, 3);
add_event('board_attachment_send_image', 'g5_board_s3_send_image', G5_HOOK_DEFAULT_PRIORITY, 1);
add_replace('board_attachment_shared', 'g5_board_s3_is_shared', G5_HOOK_DEFAULT_PRIORITY, 2);
add_replace('board_attachment_copy_record', 'g5_board_s3_copy_record', G5_HOOK_DEFAULT_PRIORITY, 3);
add_event('board_attachment_unlinked', 'g5_board_s3_remove', G5_HOOK_DEFAULT_PRIORITY, 1);
