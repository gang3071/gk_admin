<?php

use addons\webman\model\AdminDepartment;

return [
    'add' => 'Add menu',
    'title' => 'System Menu Management',
    'fields' => [
        'top' => 'Top menu',
        'pid' => 'Previous menu',
        'name' => 'Menu name',
        'url' => 'Menu link',
        'icon' => 'menu icon',
        'sort' => 'sort',
        'status' => 'status',
        'open' => 'Menu expansion',
        'super_status' => 'Super administrator status',
        'type' => 'Menu type',
    ],
    'options' => [
        'admin_visible' => [
            [1 => 'display'],
            [0 => 'Hide']
        ]
    ],
    'type' => [
        AdminDepartment::TYPE_DEPARTMENT => 'Terminal menu',
        AdminDepartment::TYPE_CHANNEL => 'Channel Menu',
        AdminDepartment::TYPE_AGENT => 'Agent Menu',
        AdminDepartment::TYPE_STORE => 'Store Menu',
    ],
    'titles' => [
        'home' => 'Home',
        'system' => 'system',
        'system_manage' => 'System management',
        'config_manage' => 'Configuration management',
        'attachment_manage' => 'Attachment management',
        'permissions_manage' => 'Permission management',
        'admin' => 'User management',
        'role_manage' => 'Role management',
        'menu_manage' => 'Menu management',
        'plug_manage' => 'Plug-in management',
        'department_manage' => 'Department management',
        'post_manage' => 'Post management',
        /** General backend */
        'admin_manage' => 'General backend',
        'data_center' => 'data center',
        //User management
        'user_manage' => 'Player management',
        'user_manage_list' => 'Player list',
        'accounting_change_records' => 'Accounting change records',
        'player_points_records' => 'Points records',
        //game management
        'game_manager' => 'Game management',
        'game_category' => 'Game category',
        'machine_category' => 'Machine category',
        'machine_list' => 'Machine list',
        'machine_information' => 'Machine information',
        //financial data
        'financial_data' => 'Financial data',
        'transfer_point_record' => 'Transfer point record',
        'recharge_record' => 'Open Score record',
        'withdrawal_records' => 'Wash Score records',
        //Report Center
        'report_center' => 'Report Center',
        'machine_report' => 'Machine report',
        'up_and_down_report' => 'Up and down report',
        'store_profit_report' => 'Store Profit Report',
        //Client management
        'client_manager' => 'Client management',
        'rotation_chart_manager' => 'rotation chart management',
        'announcement_manager' => 'Announcement Management',
        'system_settings' => 'System settings',
        //channel management
        'channel_manager' => 'Channel Management',
        'channel_list' => 'channel list',
        'currency_manager' => 'currency management',
        /** Channel backend */
        'channel_manage' => 'channel backend',
        'channel_data_center' => 'data center',
        //Coin dealer management
        'channel_coin_merchant_manage' => 'Coin Merchant Management',
        'channel_coin_merchant_list' => 'Coin merchant list',
        'channel_coin_merchant_recharge_records' => 'Coin merchant open score records',
        'channel_coin_merchant_transaction_records' => 'Coin merchant transaction records',
        //Device management
        'channel_device_manage' => 'Device Management',
        'channel_device_list' => 'Device List',
        //Player management
        'channel_player_manage' => 'Player management',
        'channel_player_list' => 'Player list',
        'player_id_card_blacklist' => 'ID Card Blacklist',
        'channel_player_accounting_change_records' => 'Accounting change records',
        'player_points_records' => 'Points records',
        //machine management
        'channel_machine_manage' => 'Machine management',
        'channel_machine_information' => 'Machine information',
        'channel_machine_report' => 'Machine report',
        'channel_up_and_down_report' => 'Up and down report',
        'channel_machine_list' => 'Machine List',
        'machine_strategy_list' => 'Machine Strategy',
        'machine_producer' => 'Manufacturer list',
        //Front-end configuration
        'channel_client_manager' => 'Client management',
        'channel_rotation_chart_manager' => 'Carousel chart management',
        'channel_marquee_manager' => 'System configuration',
        'channel_announcement_manager' => 'Announcement Management',
        //Financial management
        'channel_financial_manager' => 'Financial Management',
        'channel_recharge_review' => 'Open Score review',
        'channel_withdrawal_review' => 'Wash Score review',
        'channel_withdrawal_and_payment' => 'Wash Score',
        'channel_recharge_record' => 'Open Score Record',
        'channel_talk_recharge_records' => 'QTalk open score records',
        'channel_withdrawal_records' => 'Wash Score records',
        'channel_talk_withdrawal_records' => 'QTalk wash score records',
        'channel_recharge_channel_configuration' => 'Open Score channel configuration',
        'channel_financial_operation_records' => 'Financial operation records',
        //Permission management
        'channel_auth_manager' => 'Permission management',
        'channel_admin_user_manager' => 'User management',
        'channel_post_manager' => 'Post management',
        /** TODO start translation */
        //Activity management
        'activity' => 'activity management',
        'activity_index' => 'activity list',
        'player_activity_record' => 'Activity participation record',
        'player_activity_record_examine' => 'Reward collection review',
        'player_activity_record_receive' => 'Activity receipt record',
        //Promotion management
        'promotion_management' => 'Promotion management',
        'promoter_list' => 'Promoter list',
        'profit_record' => 'Profit report',
        'profit_settlement_record' => 'Profit settlement record',
        //Bonus management
        'lottery_management' => 'Lottery management',
        'lottery_list' => 'Lottery list',
        'lottery_audit_list' => 'Lottery audit',
        'lottery_records' => 'Lottery collection record',
        //Coin dealer management
        'coin_management' => 'Coin Business Management',
        'coin_list' => 'Coin dealer list',
        'coin_recharge_record' => 'Coin dealer open score record',
        //Log center
        'log_center' => 'Log center',
        'machine_keeping_log' => 'Machine keeping log',
        'player_edit_log' => 'Player profile modification log',
        'machine_operation_log' => 'Machine operation log',
        'machine_edit_log' => 'Machine change log',
        'lottery_add_log' => 'Lottery pool accumulation log',
        'player_money_edit_log' => 'Wallet operation log',
        'machine_ctrl_log' => 'Machine control log',
        'computer_game' => 'computer game',
        'game_platforms' => 'List of gaming platforms',
        'game_transfer_record' => 'Game transfer records',
        'play_game_record' => 'Game Records',
        'game_platform_profit' => 'Game platform profit sharing',
        //Store Configuration
        'store_setting_manage' => 'Store System Configuration',
        'store_open_score_setting' => 'Store Credit Configuration',
        'store_purchase_score_setting' => 'Vending Machine Score Purchase Configuration',
        'store_shift_handover_record' => 'Shift Handover Record',
        //Agent Management
        'agent_management' => 'Agent Management',
        //Store Management
        'store_management' => 'Store Management',
        //Agent Lottery Management
        'agent_lottery_management' => 'Lottery Management',
        //Store Lottery Management
        'store_lottery_management' => 'Lottery Management',
        //Deposit Bonus Management (Admin)
        'deposit_bonus_manage' => 'Deposit Bonus Management',
        'deposit_bonus_activity' => 'Activity Management',
        'deposit_bonus_qrcode' => 'Order Management',
        'deposit_bonus_statistics' => 'Statistics Report',
        'deposit_bonus_bet_detail' => 'Betting Details',
        //Channel Deposit Bonus Management
        'channel_deposit_bonus_manage' => 'Deposit Bonus Management',
        'channel_deposit_bonus_activity' => 'Activity Management',
        'channel_deposit_bonus_order' => 'Order Management',
        'channel_deposit_bonus_statistics' => 'Statistics Report',
        'channel_deposit_bonus_bet_detail' => 'Betting Details',
        //Agent/Store Game Log
        'agent_game_log' => 'Game Log Report',
        'agent_game_log_list' => 'Report List',
        'store_game_log' => 'Game Log Report',
        'store_game_log_list' => 'Report List',
        //Agent Financial Management
        'agent_financial_management' => 'Financial Management',
        'agent_recharge_record' => 'Open Score Records',
        'agent_withdraw_record' => 'Wash Score Records',
        //Agent Game Management
        'agent_game_management' => 'Game Management',
        'agent_game_record' => 'Game Records',
        //Agent Deposit Bonus Management
        'agent_deposit_bonus_manage' => 'Deposit Bonus Management',
        'agent_deposit_bonus_activity' => 'Activity Management',
        'agent_deposit_bonus_qrcode' => 'Order Management',
        'agent_deposit_bonus_order' => 'Order Management',
        'agent_deposit_bonus_statistics' => 'Statistics Report',
        'agent_deposit_bonus_bet_detail' => 'Betting Details',
        'agent_deposit_bonus_task' => 'Wagering Tasks',
        //Agent Profit Management
        'agent_profit' => 'Profit Management',
        'agent_profit_statistics' => 'Profit Statistics',
        'agent_profit_records' => 'Profit Records',
        'agent_settlement_records' => 'Settlement Records',
        'agent_store_profit_report' => 'Store Profit Report',
        //Store Player Management
        'store_player' => 'Player Management',
        'store_player_list' => 'Player List',
        'store_device_list' => 'Device List',
        'store_player_delivery_record' => 'Account Change Records',
        //Store Deposit Bonus Management
        'store_deposit_bonus_manage' => 'Deposit Bonus Management',
        'store_deposit_bonus_activity' => 'Activity Management',
        'store_deposit_bonus_order' => 'Order Management',
        'store_deposit_bonus_statistics' => 'Statistics Report',
        'store_deposit_bonus_bet_detail' => 'Betting Details',
        'store_deposit_bonus_task' => 'Wagering Tasks',
        //Store Financial Management
        'store_financial_manage' => 'Credit Management Center',
        'store_recharge_record' => 'Credit Addition Records',
        'store_withdraw_record' => 'Credit Wash Score Records',
        //Store Game Management
        'store_game_manage' => 'Game Management',
        'store_game_record' => 'Game Records',
        'store_deposit_bonus_qrcode' => 'Order Management',
        //Auto Shift Management
        'auto_shift_management' => 'Auto Shift',
        'auto_shift_config' => 'Shift Configuration',
        'auto_shift_logs' => 'Execution Logs',
        //Limit Group Management (Admin)
        'limit_group' => 'Limit Management',
        'limit_group_list' => 'Limit Group Management',
        'limit_group_config' => 'Platform Configuration',
        //Channel Limit Group Management
        'channel_limit_group' => 'Limit Management',
        'channel_admin_limit_group' => 'Store Limit Allocation',
        //Channel Store Profit Report
        'channel_store_profit_report' => 'Store Profit Report',
        //Channel Store Finance Summary
        'store_finance_report' => 'Store Finance Summary',
        /** TODO end translation */
        //New Menu Translations (2026-05-13)
        'plugin_manage' => 'Plugin Management',
        'game_list' => 'Game List',
        'machine_label' => 'Machine Label',
        'sms_log' => 'SMS Log',
        'player_report' => 'Player Report',
        'national_promoter_manage' => 'National Promoter Management',
        'user_level_setting' => 'User Level Setting',
        'invite_reward' => 'Invite Reward',
        'bank_list' => 'Bank List',
        'national_promoter_report' => 'National Promoter Report',
        'profit_detail' => 'Profit Detail',
        'reverse_water_manage' => 'Reverse Water Management',
        'reverse_water_activity' => 'Reverse Water Activity',
        'reverse_water_reward_record' => 'Reverse Water Reward Record',
        'tencent_cloud_config' => 'Tencent Cloud Configuration',
        'profit_report' => 'Profit Report',
        'admin_operation' => 'Admin Operation',
        'coin_withdraw_record' => 'Coin Withdraw Record',
        'machine_reward_report' => 'Machine Reward Report',
        'admin_operation_log' => 'Admin Operation Log',
        'profit_settlement' => 'Profit Settlement',
        'profit_manage' => 'Profit Management',
        'offline_agent' => 'Offline Agent',
        'offline_agent_manage' => 'Offline Agent Management',
        'offline_agent_list' => 'Offline Agent List',
        'settlement_record' => 'Settlement Record',
        'game_lottery' => 'Game Lottery',
        'game_player' => 'Game Player',
        'agent_manage' => 'Agent Backend',
        'store_manage' => 'Store Backend',
        'agent_center' => 'Agent Center',
        'store_list' => 'Store List',
        'device_list_tw' => 'Device List',
        'store_center' => 'Store Center',
        'store_machine_manage' => 'Store Machine Management',
        'lottery_receive' => 'Lottery Receive',
        'financial_management' => 'Financial Management',
        'device_manage' => 'Device Management',
        'device_list' => 'Device List',
        'shift_handover_record' => 'Shift Handover Record',
        'limit_management' => 'Limit Management',
        'limit_group_management' => 'Limit Group Management',
        'platform_config' => 'Platform Configuration',
        //VIP Level Management
        'vip_level' => 'VIP Level Management',
        'channel_vip_level' => 'VIP Level Management',
        //Lottery Ticket Management
        'lottery_ticket_manage' => 'Lottery Ticket Management',
        'lottery_ticket_dashboard' => 'Active Campaigns',
        'lottery_ticket_history' => 'Campaign History',
        'lottery_ticket_records' => 'Winning Records',
        //Agent Backend Lottery Ticket Management
        'agent_lottery_ticket_management' => 'Lottery Ticket Management',
        'agent_lottery_ticket_activity_list' => 'Lottery Activities',
        'agent_lottery_ticket_list' => 'Lottery Tickets',
        'agent_lottery_ticket_record_list' => 'Winning Records',
        'agent_lottery_ticket_win_record_list' => 'Winning Records',  // Old menu name (compatibility)
        //Store Lottery Ticket Management
        'store_lottery_ticket_management' => 'Lottery Ticket Management',
        'store_lottery_ticket_activity_list' => 'Lottery Activities',
        'store_lottery_ticket_list' => 'Lottery Tickets',
        'store_lottery_ticket_record_list' => 'Winning Records',
        //Ticket Management
        'ticket_management' => 'Ticket Management',
        'ticket_record_list' => 'Ticket Records',
        'ticket_redeem_list' => 'Redeem Records',
        // Dish Management
        'dish_manage' => 'Dish Management',
        'dish_category' => 'Dish Categories',
        'dish' => 'Dish List',
        'dish_order' => 'Dish Orders',
        'dish_order_report_item' => 'Order Detail Report',
        // Red Packet Wall
        'red_packet_manage' => 'Red Packet Wall',
        'red_packet_activity_list' => 'Activity Management',
        'red_packet_winning_records' => 'Red Packet Records',
        'spin_reward_manage' => 'Spin Reward',
        'spin_reward_activity_list' => 'Spin Reward Activities',
        'spin_reward_records' => 'Spin Reward Records',
        // Store Red Packet Wall
        'store_red_packet_records' => 'Red Packet Records',
        'store_spin_reward_records' => 'Spin Reward Records',
        // Leaderboard
        'leaderboard' => 'Leaderboard',
        // Vendor Report
        'game_vendor_report' => 'Vendor Data',
        //Admin Offline Machine Management
        'offline_machine_manage' => 'Offline Machine Management',
        'offline_machine_list' => 'Offline Machines',
        //Store Offline Machine Management
        'store_offline_machine' => 'Offline Machines',
        'store_offline_machine_list' => 'Machine List',
        'store_offline_machine_info' => 'Machine Info',
        'player_behavior' => 'Player Behavior Analysis',
    ],
    'help' => [
        'controlled_menu' => 'This menu is controlled by feature toggle, name cannot be modified',
        'name_readonly' => 'Menu name is managed by migration files, cannot be modified through UI',
        'use_migration' => '(Please use migration files to create menus)',
        'create_by_migration' => 'Menus must be created through migration files, not through UI',
    ],
    'error' => [
        'create_disabled' => 'Creating menus through UI is disabled, please use migration files (Phinx)',
        'name_readonly' => 'Menu name is read-only and cannot be modified',
    ]
];
