<?php

return [
    'title' => 'Store Profit Report',

    // Fields
    'fields' => [
        'id' => 'ID',
        'store_name' => 'Store Name',
        'device_count' => 'Device Count',
        'store_username' => 'Username',
        'agent_name' => 'Agent',
        'remark' => 'Remark',
        'recharge_amount' => 'Stored Value',
        'open_score_amount' => 'Stored Value',
        'withdraw_amount' => 'Wash Score',
        'machine_put_point' => 'Coin Deposit',
        'incoming_ticket_amount' => 'Incoming Ticket',
        'ticket_redeem_amount' => 'Ticket Redeem',
        'ticket_open_score_amount' => 'Ticket Open Score',
        'counter_ticket_amount' => 'Counter Ticket',
        'storage_ticket_purchase' => 'Storage Ticket Purchase',
        'counter_redeem_amount' => 'Counter Redeem',
        'storage_recharge' => 'Storage Recharge',
        'redeem_amount' => 'Redeem',
        'redeem_machine_amount' => 'Machine Redeem',
        'ticket_unredeemed_amount' => 'Unredeemed',
        'experience_coupon_amount' => 'Experience Coupon',
        'welfare_coupon_amount' => 'Welfare Coupon',
        'electronic_lottery_amount' => 'E-Game Lottery',
        'slot_lottery_amount' => 'Slot Lottery',
        'steel_ball_lottery_amount' => 'Steel Ball Lottery',
        'activity_total' => 'Activity Rewards',
        'lottery_ticket_reward_amount' => 'Lottery Ticket Reward',
        'red_packet_reward_amount' => 'Red Packet Wall Reward',
        'spin_reward_amount' => 'Spin Activity Reward',
        'electronic_game_bet_amount' => 'E-Game Bet',
        'machine_bet_amount' => 'Machine Bet',
        'total_income' => 'Total Income',
        'total_expense' => 'Total Expense',
        'total_profit' => 'Profit',
        'subtotal' => 'Subtotal',
        'agent_commission' => 'Agent Commission %',
        'agent_profit' => 'Agent Profit',
        'channel_commission' => 'Channel Commission %',
        'channel_profit' => 'Channel Profit',
    ],

    // Filters
    'filter' => [
        'select_agent' => 'Select Agent',
        'all_agents' => 'All Agents',
        'select_store' => 'Select Store',
        'all_stores' => 'All Stores',
        'remark_placeholder' => 'Enter remark keyword',
        'time_range' => 'Time Range',
        'start_time' => 'Start Time',
        'end_time' => 'End Time',
        'select_shift' => 'Select Shift',
        'all_shifts' => 'All Shifts',
    ],

    // Shifts
    'shift' => [
        'morning' => 'Morning (08:00-16:00)',
        'afternoon' => 'Afternoon (16:00-00:00)',
        'night' => 'Night (00:00-08:00)',
    ],

    // Statistics
    'stats' => [
        'panel_header' => 'View Statistics',
        'loading' => 'Loading...',
        'refresh' => 'Refresh',
        'load_error' => 'Failed to load data',
        'retry' => 'Retry',
        'click_to_view' => 'Click to view statistics',
        'load_failed_msg' => 'Failed to load data, please retry',
        'total_recharge' => 'Total Open Score',
        'total_withdraw' => 'Total Wash Score',
        'total_machine_put' => 'Total Coin Deposit',
        'total_electronic_lottery' => 'Total E-Game Lottery',
        'total_slot_lottery' => 'Total Slot Lottery',
        'total_steel_ball_lottery' => 'Total Steel Ball Lottery',
        'total_subtotal' => 'Total Subtotal',
        'total_agent_profit' => 'Total Agent Profit',
        'total_channel_profit' => 'Total Channel Profit',
        'total_income' => 'Total Income',
        'total_expense' => 'Total Expense',
        'total_profit' => 'Total Profit',
        'total_activity' => 'Total Activity Bonus',
        'total_lottery_ticket_reward' => 'Total Lottery Ticket Reward',
        'total_red_packet_reward' => 'Total Red Packet Wall Reward',
        'total_spin_reward' => 'Total Spin Activity Reward',
    ],

    // Page summary
    'summary' => [
        'row_label' => 'Summary',
    ],

    // Messages
    'message' => [
        'store_not_found' => 'Store not found',
        'update_success' => 'Remark updated successfully',
    ],
];
