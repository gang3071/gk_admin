<?php

use addons\webman\model\AdminDepartment;

return [
    'add' => '添加選單',
    'title' => '系統功能表管理',
    'fields' => [
        'top' => '頂級選單',
        'pid' => '上級選單',
        'name' => '選單名稱',
        'url' => '選單連結',
        'icon' => '功能表圖示',
        'sort' => '排序',
        'status' => '狀態',
        'open' => '選單展開',
        'super_status' => '超級管理員狀態',
        'type' => '選單類型',
    ],
    'options' => [
        'admin_visible' => [
            [1 => '顯示'],
            [0 => '隱藏']
        ]
    ],
    'type' => [
        AdminDepartment::TYPE_DEPARTMENT => '總站選單',
        AdminDepartment::TYPE_CHANNEL => '通路選單',
        AdminDepartment::TYPE_AGENT => '代理選單',
        AdminDepartment::TYPE_STORE => '店機選單',
    ],
    'titles' => [
        'home' => '首頁',
        'system' => '系統',
        'system_manage' => '系統管理',
        'config_manage' => '配置管理',
        'attachment_manage' => '附件管理',
        'permissions_manage' => '許可權管理',
        'admin' => '用戶管理',
        'role_manage' => '角色管理',
        'menu_manage' => '選單管理',
        'plug_manage' => '挿件管理',
        'department_manage' => '部門管理',
        'post_manage' => '崗位管理',
        /**總後臺*/
        'admin_manage' => '總後臺',
        'data_center' => '資料中心',
//用戶管理
        'user_manage' => '玩家管理',
        'user_manage_list' => '玩家清單',
        'accounting_change_records' => '賬變記錄',
        'player_points_records' => '積分記錄',
//遊戲管理
        'game_manager' => '遊戲管理',
        'game_category' => '遊戲類別',
        'machine_category' => '機台類別',
        'machine_list' => '機台清單',
        'machine_information' => '機台資訊',
//財務資料
        'financial_data' => '財務資料',
        'transfer_point_record' => '轉點記錄',
        'recharge_record' => '開分記錄',
        'withdrawal_records' => '洗分記錄',
//報表中心
        'report_center' => '報表中心',
        'machine_report' => '機台報表',
        'up_and_down_report' => '上下分報表',
        'store_profit_report' => '店家分潤報表',
//用戶端管理
        'client_manager' => '用戶端管理',
        'rotation_chart_manager' => '輪播圖管理',
        'announcement_manager' => '公告管理',
        'system_settings' => '系統設置',
//管道管理
        'channel_manager' => '管道管理',
        'channel_list' => '通路清單',
        'currency_manager' => '貨幣管理',
        /**通路後臺*/
        'channel_manage' => '通路後臺',
        'channel_data_center' => '資料中心',
//幣商管理
        'channel_coin_merchant_manage' => '幣商管理',
        'channel_coin_merchant_list' => '幣商清單',
        'channel_coin_merchant_recharge_records' => '幣商開分記錄',
        'channel_coin_merchant_transaction_records' => '幣商交易記錄',
//设备管理
        'channel_device_manage' => '設備管理',
        'channel_device_list' => '設備列表',
//玩家管理
        'channel_player_manage' => '玩家管理',
        'channel_player_list' => '玩家列表',
        'player_id_card_blacklist' => '黑名單列表',
        'channel_player_accounting_change_records' => '賬變記錄',
//機台管理
        'channel_machine_manage' => '機台管理',
        'channel_machine_information' => '機台資訊',
        'channel_machine_report' => '機台報表',
        'channel_up_and_down_report' => '上下分報表',
        'channel_machine_list' => '機台列表',
        'machine_strategy_list' => '機台攻略',
        'machine_producer' => '廠家清單',
//前端配寘
        'channel_client_manager' => '用戶端管理',
        'channel_rotation_chart_manager' => '輪播圖管理',
        'channel_marquee_manager' => '系統配寘',
        'channel_announcement_manager' => '公告管理',
//財務管理
        'channel_financial_manager' => '財務管理',
        'channel_recharge_review' => '開分稽核',
        'channel_withdrawal_review' => '洗分稽核',
        'channel_withdrawal_and_payment' => '洗分打款',
        'channel_recharge_record' => '開分記錄',
        'channel_talk_recharge_records' => 'QTalk開分記錄',
        'channel_withdrawal_records' => '洗分記錄',
        'channel_talk_withdrawal_records' => 'QTalk洗分記錄',
        'channel_recharge_channel_configuration' => '開分通路配寘',
        'channel_financial_operation_records' => '財務操作記錄',
//許可權管理
        'channel_auth_manager' => '許可權管理',
        'channel_admin_user_manager' => '用戶管理',
        'channel_post_manager' => '崗位管理',
        /** TODO start翻譯*/
//活動管理
        'activity' => '活動管理',
        'activity_index' => '活動清單',
        'player_activity_record' => '活動參與記錄',
        'player_activity_record_examine' => '獎勵領取稽核',
        'player_activity_record_receive' => '活動領取記錄',
//推廣管理
        'promotion_management' => '推廣管理',
        'promoter_list' => '推廣員清單',
        'profit_record' => '分潤報表',
        'profit_settlement_record' => '分潤結算記錄',
//彩金管理
        'lottery_management' => '彩金管理',
        'lottery_list' => '彩金清單',
        'lottery_audit_list' => '彩金稽核',
        'lottery_records' => '彩金領取記錄',
//幣商管理
        'coin_management' => '幣商管理',
        'coin_list' => '幣商清單',
        'coin_recharge_record' => '幣商開分記錄',
//日誌中心
        'log_center' => '日誌中心',
        'machine_keeping_log' => '機台保留日誌',
        'player_edit_log' => '玩家資料修改日誌',
        'machine_operation_log' => '機台操作日誌',
        'machine_edit_log' => '機台異動日誌',
        'lottery_add_log' => '彩金獎池累積日誌',
        'player_money_edit_log' => '錢包操作日誌',
        'machine_ctrl_log' => '機台控制日誌',
        'computer_game' => '電子遊戲',
        'game_platforms' => '遊戲平臺清單',
        'game_transfer_record' => '轉帳記錄',
        'play_game_record' => '遊戲記錄',
        'game_platform_profit' => '遊戲平臺分潤',
        //店機配置
        'store_setting_manage' => '店機系統配置',
        'store_open_score_setting' => '店機開分配置',
        'store_purchase_score_setting' => '儲值機購分配置',
        'store_shift_handover_record' => '交班記錄',
        //代理管理
        'agent_management' => '代理管理',
        //店機管理
        'store_management' => '店機管理',
        //代理彩金管理
        'agent_lottery_management' => '彩金管理',
        //店機彩金管理
        'store_lottery_management' => '彩金管理',
        //開分滿贈管理（管理後台）
        'deposit_bonus_manage' => '開分滿贈管理',
        'deposit_bonus_activity' => '活動管理',
        'deposit_bonus_qrcode' => '訂單管理',
        'deposit_bonus_statistics' => '統計報表',
        'deposit_bonus_bet_detail' => '押碼明細',
        //渠道後台開分滿贈管理
        'channel_deposit_bonus_manage' => '開分滿贈管理',
        'channel_deposit_bonus_activity' => '活動管理',
        'channel_deposit_bonus_order' => '訂單管理',
        'channel_deposit_bonus_statistics' => '統計報表',
        'channel_deposit_bonus_bet_detail' => '押碼明細',
        //代理/店機上下分報表
        'agent_game_log' => '上下分報表',
        'agent_game_log_list' => '報表列表',
        'store_game_log' => '上下分報表',
        'store_game_log_list' => '報表列表',
        //代理後台財務管理
        'agent_financial_management' => '財務管理',
        'agent_recharge_record' => '開分記錄',
        'agent_withdraw_record' => '洗分記錄',
        //代理後台電子遊戲管理
        'agent_game_management' => '電子遊戲管理',
        'agent_game_record' => '遊戲記錄',
        //代理後台開分滿贈管理
        'agent_deposit_bonus_manage' => '開分滿贈管理',
        'agent_deposit_bonus_activity' => '活動管理',
        'agent_deposit_bonus_qrcode' => '訂單管理',
        'agent_deposit_bonus_order' => '訂單管理',
        'agent_deposit_bonus_statistics' => '統計報表',
        'agent_deposit_bonus_bet_detail' => '押碼明細',
        'agent_deposit_bonus_task' => '打碼量任務',
        //代理後台分潤管理
        'agent_profit' => '分潤管理',
        'agent_profit_statistics' => '分潤統計',
        'agent_profit_records' => '分潤記錄',
        'agent_settlement_records' => '結算記錄',
        'agent_store_profit_report' => '店家分潤報表',
        //店機後台設備管理
        'store_player' => '玩家管理',
        'store_player_list' => '玩家列表',
        'store_device_list' => '設備列表',
        'store_player_delivery_record' => '帳變記錄',
        //店機後台開分滿贈管理
        'store_deposit_bonus_manage' => '開分滿贈管理',
        'store_deposit_bonus_activity' => '活動管理',
        'store_deposit_bonus_order' => '訂單管理',
        'store_deposit_bonus_statistics' => '統計報表',
        'store_deposit_bonus_bet_detail' => '押碼明細',
        'store_deposit_bonus_task' => '打碼量任務',
        //店機後台財務管理
        'store_financial_manage' => '開洗分中心',
        'store_recharge_record' => '開分記錄',
        'store_withdraw_record' => '洗分記錄',
        //店機後台電子遊戲管理
        'store_game_manage' => '電子遊戲管理',
        'store_game_record' => '遊戲記錄',
        'store_deposit_bonus_qrcode' => '訂單管理',
        //自動交班管理
        'auto_shift_management' => '自動交班',
        'auto_shift_config' => '交班配置',
        'auto_shift_logs' => '執行日誌',
        //限紅組管理（總後台）
        'limit_group' => '限紅管理',
        'limit_group_list' => '限紅組管理',
        'limit_group_config' => '平臺配置',
        //渠道限紅管理
        'channel_limit_group' => '限紅管理',
        'channel_admin_limit_group' => '店家限紅分配',
        //渠道後台店家分潤報表
        'channel_store_profit_report' => '店家分潤報表',
        //渠道後台門店財務匯總
        'store_finance_report' => '門店財務匯總',
        //新增菜單翻譯（2026-05-13）
        'plugin_manage' => '插件管理',
        'game_list' => '遊戲列表',
        'machine_label' => '機器標籤',
        'sms_log' => '短信日誌',
        'player_report' => '玩家報表',
        'national_promoter_manage' => '全民代理管理',
        'user_level_setting' => '用戶等級設置',
        'invite_reward' => '邀請人數獎勵',
        'bank_list' => '銀行列表',
        'national_promoter_report' => '全民代理報表',
        'profit_detail' => '分潤明細',
        'reverse_water_manage' => '反水管理',
        'reverse_water_activity' => '反水活動',
        'reverse_water_reward_record' => '反水獎勵記錄',
        'tencent_cloud_config' => '騰訊雲配置',
        'profit_report' => '分潤報表',
        'admin_operation' => '管理員操作',
        'coin_withdraw_record' => '幣商提現記錄',
        'machine_reward_report' => '機台大賞報表',
        'admin_operation_log' => '管理員操作日誌',
        'profit_settlement' => '分潤結算',
        'profit_manage' => '分潤管理',
        'offline_agent' => '線下代理',
        'offline_agent_manage' => '線下代理管理',
        'offline_agent_list' => '線下代理列表',
        'settlement_record' => '結算記錄',
        'game_lottery' => '電子遊戲彩金',
        'game_player' => '遊戲玩家',
        'agent_manage' => '代理後台',
        'store_manage' => '店機後台',
        'agent_center' => '代理中心',
        'store_list' => '店家列表',
        'device_list_tw' => '設備列表',
        'store_center' => '店機中心',
        'store_machine_manage' => '店機管理',
        'lottery_receive' => '彩金領取',
        'financial_management' => '財務管理',
        'device_manage' => '設備管理',
        'device_list' => '設備列表',
        'shift_handover_record' => '交班記錄',
        'limit_management' => '限紅管理',
        'limit_group_management' => '限紅組管理',
        'platform_config' => '平台配置',
        //VIP等級管理
        'vip_level' => 'VIP等級管理',
        'channel_vip_level' => 'VIP等級管理',
        //摸奖券管理
        'lottery_ticket_manage' => '摸獎券管理',
        'lottery_ticket_dashboard' => '進行中的活動',
        'lottery_ticket_history' => '歷史活動記錄',
        'lottery_ticket_records' => '中獎記錄',
        //代理后台摸奖券管理
        'agent_lottery_ticket_management' => '摸獎券管理',
        'agent_lottery_ticket_activity_list' => '摸獎券活動',
        'agent_lottery_ticket_list' => '摸獎券列表',
        'agent_lottery_ticket_record_list' => '中獎記錄',
        'agent_lottery_ticket_win_record_list' => '中獎記錄',  // 旧菜单名（兼容）
        //店家后台摸奖券管理
        'store_lottery_ticket_management' => '摸獎券管理',
        'store_lottery_ticket_activity_list' => '摸獎券活動',
        'store_lottery_ticket_list' => '摸獎券列表',
        'store_lottery_ticket_record_list' => '中獎記錄',
        //出票管理
        'ticket_management' => '出票管理',
        'ticket_record_list' => '出票記錄',
        'ticket_redeem_list' => '核銷記錄',
        //總站線下機台管理
        'offline_machine_manage' => '線下機台管理',
        'offline_machine_list' => '線下機台',
        //店家后台线下机台管理
        'store_offline_machine' => '線下機台',
        'store_offline_machine_list' => '機台列表',
        'store_offline_machine_info' => '機台資訊',
        // 餐點管理
        'dish_manage' => '餐點管理',
        'dish_category' => '餐點分類',
        'dish' => '餐點列表',
        'dish_order' => '餐點訂單',
        'dish_order_report_item' => '訂單明細報表',
        // 紅包牆管理
        'red_packet_manage' => '紅包牆管理',
        'red_packet_activity_list' => '活動管理',
        'red_packet_winning_records' => '紅包中獎記錄',
        'spin_reward_manage' => '轉數獎勵管理',
        'spin_reward_activity_list' => '活動管理',
        'spin_reward_records' => '轉數獎勵贈送記錄',
        // 門店後台紅包牆
        'store_red_packet_records' => '紅包中獎記錄',
        'store_spin_reward_records' => '轉數獎勵贈送記錄',
        // 排行榜
        'leaderboard' => '排行榜',
        // 廠商數據報表
        'game_vendor_report' => '廠商數據',
        'player_behavior' => '玩家行為分析',
    ],
    'help' => [
        'controlled_menu' => '此菜單受功能開關控制，名稱不可修改',
        'name_readonly' => '菜單名稱由遷移文件管理，不可通過界面修改',
        'use_migration' => '（請使用遷移文件創建菜單）',
        'create_by_migration' => '菜單必須通過遷移文件創建，不能通過界面直接添加',
    ],
    'error' => [
        'create_disabled' => '禁止通過界面創建菜單，請使用遷移文件（Phinx）創建',
        'name_readonly' => '菜單名稱為只讀，不可修改',
    ]
];
