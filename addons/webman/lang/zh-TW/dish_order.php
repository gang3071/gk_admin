<?php

return [
    'title' => '餐點訂單',
    'fields' => [
        'id' => 'ID',
        'order_no' => '訂單編號',
        'player_id' => '玩家',
        'department_id' => '渠道/部門',
        'admin_user_id' => '門店',
        'device_id' => '設備',
        'total_amount' => '總額',
        'status' => '狀態',
        'remark' => '備註',
        'created_at' => '創建時間',
        'updated_at' => '更新時間'
    ],
    'reportItem' => [
        'title' => '餐點訂單明細報表',
        'quantity' => '總數量',
        'subtotal' => '總積分'
    ],
    'status' => [
        0 => '待確認',
        1 => '已確認',
        2 => '製作中',
        3 => '已完成',
        4 => '已取消'
    ],
    'confirm_set_status' => '確定要將訂單{order_no}設為{status}嗎？',
    'update_status_success' => '訂單狀態已更新',
    'update_status_failed' => '訂單狀態更新失敗',
    'order_not_found' => '訂單不存在或無操作權限',
    'status_locked' => '訂單已完成或已取消，不可再變更',
    'cancel_refund' => '訂單取消退積分'
];
