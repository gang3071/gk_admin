<?php

return [
    'title' => '餐点订单',
    'fields' => [
        'id' => 'ID',
        'order_no' => '订单编号',
        'player_id' => '玩家',
        'department_id' => '渠道/部门',
        'admin_user_id' => '门店',
        'device_id' => '设备',
        'total_amount' => '总额',
        'status' => '状态',
        'remark' => '备注',
        'created_at' => '创建时间',
        'updated_at' => '更新时间'
    ],
    'reportItem' => [
        'title' => '餐点订单明细报表',
        'quantity' => '总数量',
        'subtotal' => '总积分'
    ],
    'status' => [
        0 => '待确认',
        1 => '已确认',
        2 => '制作中',
        3 => '已完成',
        4 => '已取消'
    ],
    'confirm_set_status' => '确定要将订单{order_no}设为{status}吗？',
    'update_status_success' => '订单状态已更新',
    'update_status_failed' => '订单状态更新失败',
    'order_not_found' => '订单不存在或无操作权限',
    'status_locked' => '订单已完成或已取消，不可再变更',
    'cancel_refund' => '订单取消退积分'
];

