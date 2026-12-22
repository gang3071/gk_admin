<?php

return [
    'title' => 'Leaderboard Details',
    'fields' => [
        'id' => 'ID',
        'leaderboard_id' => 'Leaderboard',
        'player_id' => 'Player',
        'store_admin_id' => 'Store',
        'rank' => 'Rank',
        'score' => 'Score',
        'prize_amount' => 'Prize Amount',
        'grant_status' => 'Distribution Status',
        'granted_at' => 'Claimed At',
        'grant_time' => 'Distributed At',
        'grant_way' => 'Distribution Method',
        'grant_admin_id' => 'Distributed By',
        'grant_ip' => 'Distribution IP',
        'created_at' => 'Created At',
        'updated_at' => 'Updated At'
    ],
    'grant_status' => [
        0 => 'Pending',
        1 => 'Claimed',
        2 => 'Claimable'
    ],
    'grant_way' => [
        0 => 'Pending',
        1 => 'Automatic',
        2 => 'Manual'
    ],
    'granted_at' => [
        'start' => 'Claim Start Time',
        'end' => 'Claim End Time'
    ],
    'buttonGrant' => 'Distribute Reward',
    'confirmGrant' => 'Confirm Distributing Leaderboard Reward?',
    'errorGrant' => 'Data error. Please confirm that the leaderboard period has ended, the bonus is greater than 0, and it has not been distributed yet.',
    'errorGrantPermissions' => 'Unauthorized operation.',
    'successGrant' => 'Claimable reward created.',
];

