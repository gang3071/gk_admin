<?php

return [
    'title' => 'ランキング詳細',
    'fields' => [
        'id' => 'ID',
        'leaderboard_id' => 'ランキング',
        'player_id' => 'プレイヤー',
        'store_admin_id' => '店舗',
        'rank' => '順位',
        'score' => 'スコア',
        'prize_amount' => '賞金',
        'grant_status' => '付与状態',
        'granted_at' => '受取時間',
        'grant_time' => '付与時間',
        'grant_way' => '付与方法',
        'grant_admin_id' => '付与者',
        'grant_ip' => '付与IP',
        'created_at' => '作成日時',
        'updated_at' => '更新日時'
    ],
    'grant_status' => [
        0 => '未付与',
        1 => '受取済',
        2 => '受取待ち'
    ],
    'grant_way' => [
        0 => '未付与',
        1 => '自動付与',
        2 => '手動付与'
    ],
    'granted_at' => [
        'start' => '受取開始時間',
        'end' => '受取終了時間'
    ],
    'buttonGrant' => '報酬を配布',
    'confirmGrant' => 'ランキング報酬を配布しますか？',
    'errorGrant' => 'データエラー。ランキング期間が終了していること、賞金が0より大きいこと、および未配布であることを確認してください。',
    'errorGrantPermissions' => '操作権限がありません。',
    'successGrant' => '受取待ち報酬を作成しました。',
];

