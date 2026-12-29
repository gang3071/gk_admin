<?php

use addons\webman\model\AdminDepartment;

return [
    'add' => 'メニューを追加',
    'title' => 'システムメニュー管理',
    'fields' => [
        'top' => 'トップメニュー',
        'pid' => '前のメニュー',
        'name' => 'メニュー名',
        'url' => 'メニューリンク',
        'icon' => 'メニューアイコン',
        'sort' => '並べ替え',
        'status' => 'ステータス',
        'open' => 'メニュー展開',
        'super_status' => 'スーパー管理者のステータス',
        'type' => 'メニュータイプ',
    ],
    'options' => [
        'admin_visible' => [
            [1 => '表示'],
            [0 => '非表示']
        ]
    ],
    'type' => [
        AdminDepartment::TYPE_DEPARTMENT => 'ターミナルメニュー',
        AdminDepartment::TYPE_CHANNEL => 'チャンネルメニュー',
        AdminDepartment::TYPE_AGENT => 'エージェントメニュー',
        AdminDepartment::TYPE_STORE => 'ストアメニュー',
    ],
    'titles' => [
        'home' => 'ホーム',
        'system' => 'システム',
        'system_manage' => 'システム管理',
        'config_manage' => '構成管理',
        'attachment_manage' => '添付ファイル管理',
        'permissions_manage' => '権限管理',
        'admin' => 'ユーザー管理',
        'role_manage' => 'ロール管理',
        'menu_manage' => 'メニュー管理',
        'plug_manage' => 'プラグイン管理',
        'Department_manage' => '部門管理',
        'post_manage' => '投稿管理',
        /** 一般的なバックエンド */
        'admin_manage' => '一般的なバックエンド',
        'data_center' => 'データセンター',
        //ユーザー管理
        'user_manage' => 'プレイヤー管理',
        'user_manage_list' => 'プレイヤーリスト',
        'accounting_change_records' => '会計変更レコード',
        'player_points_records' => 'ポイント記録',
        //ゲーム管理
        'game_manager' => 'ゲーム管理',
        'game_category' => 'ゲームカテゴリ',
        'machine_category' => 'マシンカテゴリ',
        'machine_list' => 'マシンリスト',
        'machine_information' => 'マシン情報',
        //財務データ
        'financial_data' => '財務データ',
        'transfer_point_record' => '転送ポイントレコード',
        'recharge_record' => '開分レコード',
        'withdrawal_records' => '洗分記録',
        //レポートセンター
        'report_center' => 'レポート センター',
        'machine_report' => 'マシンレポート',
        'up_and_down_report' => 'アップアンドダウンレポート',
        'store_profit_report' => 'ストア利益レポート',
        //クライアント管理
        'client_manager' => 'クライアント管理',
        'rotation_chart_manager' => 'ローテーションチャート管理',
        'payment_manager' => 'アナウンス管理',
        'system_settings' => 'システム設定',
        //渠道管理
        'channel_manager' => 'チャンネル管理',
        'channel_list' => 'チャンネルリスト',
        'currency_manager' => '通貨管理',
        /** チャネル バックエンド */
        'channel_manage' => 'チャネル バックエンド',
        'channel_data_center' => 'データセンター',
        //コインディーラー管理
        'channel_coin_merchant_manage' => 'コイン販売者管理',
        'channel_coin_merchant_list' => 'コイン販売者リスト',
        'channel_coin_merchant_recharge_records' => 'コイン販売者の開分記録',
        'channel_coin_merchant_transaction_records' => 'コイン販売者の取引記録',
        //デバイス管理
        'channel_device_manage' => 'デバイス管理',
        'channel_device_list' => 'デバイスリスト',
        //プレイヤー管理
        'channel_player_manage' => 'プレイヤー管理',
        'channel_player_list' => 'プレイヤーリスト',
        'player_id_card_blacklist' => 'IDカードブラックリスト',
        'channel_player_accounting_change_records' => '会計変更レコード',
        'player_points_records' => 'ポイント記録',
        //マシン管理
        'channel_machine_manage' => 'マシン管理',
        'channel_machine_information' => 'マシン情報',
        'channel_machine_report' => 'マシンレポート',
        'channel_up_and_down_report' => 'アップアンドダウンレポート',
        'channel_machine_list' => 'マシンリスト',
        'machine_strategy_list' => 'マシン戦略',
        'machine_Producer' => 'メーカーリスト',
        // フロントエンドの設定
        'channel_client_manager' => 'クライアント管理',
        'channel_rotation_chart_manager' => 'カルーセル チャート管理',
        'channel_marquee_manager' => 'システム構成',
        'channel_payment_manager' => 'アナウンス管理',
        //財務管理
        'channel_financial_manager' => '財務管理',
        'channel_recharge_review' => '開分レビュー',
        'channel_withdrawal_review' => '洗分レビュー',
        'channel_withdrawal_and_payment' => '洗分と支払い',
        'channel_recharge_record' => '開分レコード',
        'channel_talk_recharge_records' => 'QTalk 開分レコード',
        'channel_withdrawal_records' => '洗分記録',
        'channel_talk_withdrawal_records' => 'QTalk 洗分記録',
        'channel_recharge_channel_configuration' => '開分チャネル構成',
        'channel_financial_operation_records' => '金融業務記録',
        //権限管理
        'channel_auth_manager' => '権限管理',
        'channel_admin_user_manager' => 'ユーザー管理',
        'channel_post_manager' => '投稿管理',
        //アクティビティ管理
        'activity' => 'アクティビティ管理',
        'activity_index' => 'アクティビティリスト',
        'player_activity_record' => 'アクティビティ参加記録',
        'player_activity_record_examine' => '報酬コレクションのレビュー',
        'player_activity_record_receive' => 'アクティビティ受信記録',
        //プロモーション管理
        'promotion_management' => 'プロモーション管理',
        'promoter_list' => 'プロモーターリスト',
        'profit_record' => '利益レポート',
        'profit_settlement_record' => '利益決済レコード',

        //ボーナス管理
        'lottery_management' => '宝くじ管理',
        'lottery_list' => '宝くじリスト',
        'lottery_audit_list' => '宝くじ監査',
        'lottery_records' => '宝くじ回収記録',
        //コインディーラー管理
        'coin_management' => 'コインビジネス管理',
        'coin_list' => 'コインディーラーリスト',
        'coin_recharge_record' => 'コインディーラーの開分記録',
        //ログセンター
        'log_center' => 'ログセンター',
        'machine_keeper_log' => 'マシン維持ログ',
        'player_edit_log' => 'プレイヤープロフィール変更ログ',
        'machine_operation_log' => 'マシン操作ログ',
        'machine_edit_log' => 'マシン変更ログ',
        'lottery_add_log' => '宝くじプール蓄積ログ',
        'player_money_edit_log' => 'ウォレット操作ログ',
        'machine_ctrl_log' => 'マシン制御ログ',
        /** TODO 翻訳終了 */
        'computer_game' => '電子ゲーム',
        'game_platforms' => 'ゲームプラットフォームリスト',
        'game_transfer_record' => '振替記録',
        'play_game_record' => 'プレイ記録',
        'game_platform_profit' => 'ゲームプラットフォームの分潤',
        //店舗設定
        'store_setting_manage' => '店舗システム設定',
        'store_open_score_setting' => '店舗チャージ設定',
        'store_purchase_score_setting' => '販売機スコア購入設定',
        'store_shift_handover_record' => '引継記録',
        //代理店管理
        'agent_management' => '代理店管理',
        //店舗管理
        'store_management' => '店舗管理',
        //代理彩金管理
        'agent_lottery_management' => '彩金管理',
        //店舗彩金管理
        'store_lottery_management' => '彩金管理',
        //入金ボーナス管理（管理後台）
        'deposit_bonus_manage' => '入金ボーナス管理',
        'deposit_bonus_activity' => '活動管理',
        'deposit_bonus_qrcode' => '注文管理',
        'deposit_bonus_statistics' => '統計レポート',
        'deposit_bonus_bet_detail' => 'ベット詳細',
        //チャネル後台入金ボーナス管理
        'channel_deposit_bonus_manage' => '入金ボーナス管理',
        'channel_deposit_bonus_activity' => '活動管理',
        'channel_deposit_bonus_order' => '注文管理',
        'channel_deposit_bonus_statistics' => '統計レポート',
        'channel_deposit_bonus_bet_detail' => 'ベット詳細',
        //代理店/店舗ゲームログ
        'agent_game_log' => 'ゲームログレポート',
        'agent_game_log_list' => 'レポートリスト',
        'store_game_log' => 'ゲームログレポート',
        'store_game_log_list' => 'レポートリスト',
        //代理店財務管理
        'agent_financial_management' => '財務管理',
        'agent_recharge_record' => '開分記録',
        'agent_withdraw_record' => '洗分記録',
        //代理店ゲーム管理
        'agent_game_management' => 'ゲーム管理',
        'agent_game_record' => 'ゲーム記録',
        //代理店入金ボーナス管理
        'agent_deposit_bonus_manage' => '入金ボーナス管理',
        'agent_deposit_bonus_activity' => '活動管理',
        'agent_deposit_bonus_qrcode' => '注文管理',
        'agent_deposit_bonus_order' => '注文管理',
        'agent_deposit_bonus_statistics' => '統計レポート',
        'agent_deposit_bonus_bet_detail' => 'ベット詳細',
        'agent_deposit_bonus_task' => 'ベット量タスク',
        //代理店利益管理
        'agent_profit' => '利益管理',
        'agent_profit_statistics' => '利益統計',
        'agent_profit_records' => '利益記録',
        'agent_settlement_records' => '決済記録',
        'agent_store_profit_report' => '店舗利益レポート',
        //店舗プレイヤー管理
        'store_player' => 'プレイヤー管理',
        'store_player_list' => 'プレイヤーリスト',
        'store_device_list' => 'デバイスリスト',
        'store_player_delivery_record' => '入出金履歴',
        'player_points_records' => 'ポイント記録',
        //店舗入金ボーナス管理
        'store_deposit_bonus_manage' => '入金ボーナス管理',
        'store_deposit_bonus_activity' => '活動管理',
        'store_deposit_bonus_order' => '注文管理',
        'store_deposit_bonus_statistics' => '統計レポート',
        'store_deposit_bonus_bet_detail' => 'ベット詳細',
        'store_deposit_bonus_task' => 'ベット量タスク',
        //店舗財務管理
        'store_financial_manage' => '入洗分センター',
        'store_recharge_record' => '入金記録',
        'store_withdraw_record' => '洗分記録',
        //店舗ゲーム管理
        'store_game_manage' => 'ゲーム管理',
        'store_game_record' => 'ゲーム記録',
        'store_deposit_bonus_qrcode' => '注文管理',
        //自動シフト管理
        'auto_shift_management' => '自動シフト',
        'auto_shift_config' => 'シフト設定',
        'auto_shift_logs' => '実行ログ',
        //制限グループ管理（総後台）
        'limit_group' => '制限管理',
        'limit_group_list' => '制限グループ管理',
        'limit_group_config' => 'プラットフォーム設定',
        //チャネル制限管理
        'channel_limit_group' => '制限管理',
        'channel_admin_limit_group' => '店舗制限配分',
        //チャンネルバックエンド店舗利益レポート
        'channel_store_profit_report' => '店舗利益レポート',
        //チャンネルバックエンド店舗財務サマリー
        'store_finance_report' => '店舗財務サマリー',
        //新しいメニュー翻訳（2026-05-13）
        'plugin_manage' => 'プラグイン管理',
        'game_list' => 'ゲームリスト',
        'machine_label' => 'マシンラベル',
        'sms_log' => 'SMSログ',
        'player_report' => 'プレイヤーレポート',
        'national_promoter_manage' => '全国プロモーター管理',
        'user_level_setting' => 'ユーザーレベル設定',
        'invite_reward' => '招待報酬',
        'bank_list' => '銀行リスト',
        'national_promoter_report' => '全国プロモーターレポート',
        'profit_detail' => '利益詳細',
        'reverse_water_manage' => 'リバースウォーター管理',
        'reverse_water_activity' => 'リバースウォーター活動',
        'reverse_water_reward_record' => 'リバースウォーター報酬記録',
        'tencent_cloud_config' => 'Tencent Cloud設定',
        'profit_report' => '利益レポート',
        'admin_operation' => '管理者操作',
        'coin_withdraw_record' => 'コイン出金記録',
        'machine_reward_report' => 'マシン報酬レポート',
        'admin_operation_log' => '管理者操作ログ',
        'profit_settlement' => '利益決済',
        'profit_manage' => '利益管理',
        'offline_agent' => 'オフライン代理店',
        'offline_agent_manage' => 'オフライン代理店管理',
        'offline_agent_list' => 'オフライン代理店リスト',
        'settlement_record' => '決済記録',
        'game_lottery' => 'ゲーム宝くじ',
        'game_player' => 'ゲームプレイヤー',
        'agent_manage' => '代理店バックエンド',
        'store_manage' => '店舗バックエンド',
        'agent_center' => '代理店センター',
        'store_list' => '店舗リスト',
        'device_list_tw' => 'デバイスリスト',
        'store_center' => '店舗センター',
        'store_machine_manage' => '店舗マシン管理',
        'lottery_receive' => '宝くじ受取',
        'financial_management' => '財務管理',
        'device_manage' => 'デバイス管理',
        'device_list' => 'デバイスリスト',
        'shift_handover_record' => 'シフト引継ぎ記録',
        'limit_management' => '制限管理',
        'limit_group_management' => '制限グループ管理',
        'platform_config' => 'プラットフォーム設定',
        //VIPレベル管理
        'vip_level' => 'VIPレベル管理',
        'channel_vip_level' => 'VIPレベル管理',
        //抽選券管理
        'lottery_ticket_manage' => '抽選券管理',
        'lottery_ticket_dashboard' => '実施中のキャンペーン',
        'lottery_ticket_history' => 'キャンペーン履歴',
        'lottery_ticket_records' => '当選記録',
        //代理店バックエンド抽選券管理
        'agent_lottery_ticket_management' => '抽選券管理',
        'agent_lottery_ticket_activity_list' => '抽選券キャンペーン',
        'agent_lottery_ticket_list' => '抽選券リスト',
        'agent_lottery_ticket_record_list' => '当選記録',
        'agent_lottery_ticket_win_record_list' => '当選記録',  // 旧メニュー名（互換性）
        //店舗バックエンド抽選券管理
        'store_lottery_ticket_management' => '抽選券管理',
        'store_lottery_ticket_activity_list' => '抽選券キャンペーン',
        'store_lottery_ticket_list' => '抽選券リスト',
        'store_lottery_ticket_record_list' => '当選記録',
        //出票管理
        'ticket_management' => '出票管理',
        'ticket_record_list' => '出票記録',
        'ticket_redeem_list' => 'チケット記録',
        //総局オフライン機台管理
        'offline_machine_manage' => 'オフライン機台管理',
        'offline_machine_list' => 'オフライン機台',
        //店舗バックエンドオフライン機台管理
        'store_offline_machine' => 'オフライン機台',
        'store_offline_machine_list' => '機台リスト',
        'store_offline_machine_info' => '機台情報',
        // メニュー管理
        'dish_manage' => 'メニュー管理',
        'dish_category' => 'メニューカテゴリ',
        'dish' => 'メニュー一覧',
        'dish_order' => '注文管理',
        'dish_order_report_item' => '注文明細レポート',
        // 紅包壁管理
        'red_packet_manage' => '紅包壁管理',
        'red_packet_activity_list' => 'アクティビティ管理',
        'red_packet_winning_records' => '紅包当選記録',
        'spin_reward_manage' => '回転報酬管理',
        'spin_reward_activity_list' => 'キャンペーン管理',
        'spin_reward_records' => '回転報酬付与履歴',
        // 店舗紅包壁
        'store_red_packet_records' => '紅包当選記録',
        'store_spin_reward_records' => '回転報酬付与履歴',
        // ランキング
        'leaderboard' => 'ランキング',
        // ベンダーデータレポート
        'game_vendor_report' => 'ベンダーデータ',
        'player_behavior' => 'プレイヤー行動分析',
    ],
    'help' => [
        'controlled_menu' => 'このメニューは機能スイッチで制御されており、名前は変更できません',
        'name_readonly' => 'メニュー名はマイグレーションファイルで管理されており、UIから変更できません',
        'use_migration' => '（マイグレーションファイルを使用してメニューを作成してください）',
        'create_by_migration' => 'メニューはマイグレーションファイルで作成する必要があり、UIから直接追加できません',
    ],
    'error' => [
        'create_disabled' => 'UIからのメニュー作成は無効です。マイグレーションファイル（Phinx）を使用してください',
        'name_readonly' => 'メニュー名は読み取り専用です。変更することはできません',
    ]
];
