<?php

return [
    'title' => 'Meal Orders',
    'fields' => [
        'id' => 'ID',
        'order_no' => 'Order No.',
        'player_id' => 'Player',
        'department_id' => 'Channel/Department',
        'admin_user_id' => 'Store',
        'device_id' => 'Device',
        'total_amount' => 'Total Amount',
        'status' => 'Status',
        'remark' => 'Remarks',
        'created_at' => 'Created At',
        'updated_at' => 'Updated At'
    ],
    'reportItem' => [
        'title' => 'Meal Order Item Report',
        'quantity' => 'Total quantity',
        'subtotal' => 'Total Points'
    ],
    'status' => [
        0 => 'Pending',
        1 => 'Confirmed',
        2 => 'Preparing',
        3 => 'Completed',
        4 => 'Cancelled'
    ],
    'confirm_set_status' => 'Set order {order_no} to {status}?',
    'update_status_success' => 'Order status updated',
    'update_status_failed' => 'Failed to update order status',
    'order_not_found' => 'Order not found or no permission',
    'status_locked' => 'Order is completed or cancelled and cannot be changed',
    'cancel_refund' => 'Order cancelled - Points refunded'
];

