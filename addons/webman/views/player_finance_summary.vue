<template>
  <div class="pfs-wrap">
    <div class="pfs-main">
      <!-- 左側：報表內容 -->
      <div class="pfs-result-wrap">
      <div class="finance-summary">

        <!-- 玩家信息欄 -->
        <div class="player-info-bar">
          <span class="player-info-label">玩家</span>
          <span class="player-info-uuid">{{ player_uuid }}</span>
          <span v-if="player_phone" class="player-info-sep">｜</span>
          <span v-if="player_phone" class="player-info-phone">{{ player_phone }}</span>
          <span v-if="player_name" class="player-info-sep">｜</span>
          <span v-if="player_name" class="player-info-name">{{ player_name }}</span>
        </div>

        <!-- 篩選區域 -->
        <a-card :body-style="{ padding: '16px' }" style="margin-bottom: 16px;">
          <a-space wrap>
            <a-select
              v-model:value="dateType"
              allow-clear
              placeholder="選擇時間類型"
              style="width: 130px"
              :options="dateTypeOptions"
              @change="onDateTypeChange"
            />
            <a-range-picker
              v-model:value="dateRange"
              :show-time="{ format: 'HH:mm:ss' }"
              format="YYYY-MM-DD HH:mm:ss"
              value-format="YYYY-MM-DD HH:mm:ss"
              style="width: 420px;"
              :placeholder="['開始時間', '結束時間']"
              :disabled="!!dateType"
            />
            <a-button type="primary" :loading="loading" @click="handleSearch">查詢</a-button>
          </a-space>
        </a-card>

        <!-- 報表頭部 -->
        <div v-if="reportMeta" class="report-header-bar">
          <span class="report-header-store">{{ player_uuid }}</span>
          <span class="report-header-sep">｜</span>
          <span class="report-header-time">{{ reportMeta.timeRange }}</span>
          <span v-if="dateType" class="report-header-shift-badge">交班週期 08:00</span>
        </div>

        <!-- 加載狀態 -->
        <div v-if="loading" style="text-align: center; padding: 60px;">
          <a-spin size="large" />
        </div>

        <!-- 報表內容 -->
        <div v-else-if="reportData">

          <!-- 1. 總覽 -->
          <a-card class="section-card">
            <template #title><span class="section-title-link" @click="scrollToDesc('desc-overview')">總覽</span></template>
            <table class="report-table">
              <thead>
                <tr>
                  <th class="th-link" @click="scrollToDesc('desc-overview-total-in')">總入</th>
                  <th class="th-link" @click="scrollToDesc('desc-overview-total-out')">總出</th>
                  <th class="th-link" @click="scrollToDesc('desc-overview-profit')">利潤</th>
                  <th class="th-link" @click="scrollToDesc('desc-overview-lottery')">總彩金<span class="note-small">電子近3月</span></th>
                  <th class="th-link" @click="scrollToDesc('desc-overview-unredeemed')">未核銷</th>
                  <th class="th-link th-rtp" @click="scrollToDesc('desc-overview-rtp')">RTP</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td class="val-income">{{ fmtIncome(reportData.overview.total_in) }}</td>
                  <td class="val-expense">{{ fmtExpense(reportData.overview.total_out) }}</td>
                  <td :class="profitClass(reportData.overview.profit)">{{ fmtNumSign(reportData.overview.profit) }}</td>
                  <td class="val-expense">{{ fmtExpense(reportData.overview.total_lottery) }}</td>
                  <td :class="profitClass(reportData.overview.unredeemed)">{{ fmtNumSign(reportData.overview.unredeemed) }}</td>
                  <td :class="['td-rtp', rtpClass(reportData.overview.rtp)]">{{ fmtPct(reportData.overview.rtp) }}</td>
                </tr>
              </tbody>
            </table>
          </a-card>

          <!-- 2. 贈點與福利明細 -->
          <a-card class="section-card">
            <template #title><span class="section-title-link" @click="scrollToDesc('desc-welfare')">贈點與福利明細</span></template>
            <table class="report-table">
              <thead>
                <tr>
                  <th class="th-link" @click="scrollToDesc('desc-welfare-vip-birthday')">VIP生日禮</th>
                  <th class="th-link" @click="scrollToDesc('desc-welfare-vip-upgrade')">VIP升級禮</th>
                  <th class="th-link" @click="scrollToDesc('desc-welfare-vip-daily')">VIP每日登陸獎</th>
                  <th class="th-link" @click="scrollToDesc('desc-welfare-activity-give')">總外贈點</th>
                  <th class="th-link" @click="scrollToDesc('desc-welfare-experience')">體驗券</th>
                  <th class="th-link" @click="scrollToDesc('desc-welfare-welfare')">福利券</th>
                  <th class="th-link" @click="scrollToDesc('desc-welfare-lottery-ticket')">摸彩獎</th>
                  <th class="th-link" @click="scrollToDesc('desc-welfare-red-packet')">紅包牆獎勵</th>
                  <th class="th-link" @click="scrollToDesc('desc-welfare-reverse-water')">返水<span class="note-small">含未領取</span></th>
                  <th class="th-link" @click="scrollToDesc('desc-welfare-children-cashback')">推廣紅利<span class="note-small">含未領取</span></th>
                  <th class="subtotal-col th-link" @click="scrollToDesc('desc-welfare-subtotal')">小計</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td class="val-expense">{{ fmtExpense(reportData.welfare.vip_birthday) }}</td>
                  <td class="val-expense">{{ fmtExpense(reportData.welfare.vip_upgrade) }}</td>
                  <td class="val-expense">{{ fmtExpense(reportData.welfare.vip_daily_login) }}</td>
                  <td class="val-expense">{{ fmtExpense(reportData.welfare.activity_give) }}</td>
                  <td class="val-expense">{{ fmtExpense(reportData.welfare.experience_coupon) }}</td>
                  <td class="val-expense">{{ fmtExpense(reportData.welfare.welfare_coupon) }}</td>
                  <td class="val-expense">{{ fmtExpense(reportData.welfare.lottery_ticket) }}</td>
                  <td class="val-expense">{{ fmtExpense(reportData.welfare.red_packet_reward) }}</td>
                  <td class="val-expense">{{ fmtExpense(reportData.welfare.reverse_water_pool) }}</td>
                  <td class="val-expense">{{ fmtExpense(reportData.welfare.children_cashback) }}</td>
                  <td class="subtotal-col val-expense">{{ fmtExpense(reportData.welfare.subtotal) }}</td>
                </tr>
              </tbody>
            </table>
          </a-card>

          <!-- 3. 電子遊戲 -->
          <a-card class="section-card">
            <template #title>
              <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                <span class="section-title-link" @click="scrollToDesc('desc-electronic')">電子遊戲</span>
                <a-tag color="blue" style="font-size:11px; font-weight:400; margin:0;">
                  <template #icon><span style="margin-right:3px;">ℹ️</span></template>
                  僅含近 3 個月數據（{{ electronicDataRange }}），超出範圍的歷史數據不計入
                </a-tag>
              </div>
            </template>
            <table class="report-table">
              <thead>
                <tr>
                  <th class="th-link" @click="scrollToDesc('desc-electronic-bet')">電子總押注</th>
                  <th class="th-link" @click="scrollToDesc('desc-electronic-win')">電子總贏分</th>
                  <th class="th-link" @click="scrollToDesc('desc-electronic-lottery')">電子彩金</th>
                  <th class="th-link" @click="scrollToDesc('desc-electronic-reverse-water')">返水<span class="note-small">含未領取</span></th>
                  <th class="th-link th-player-diff" @click="scrollToDesc('desc-electronic-diff')">玩家輸贏<span class="note-small">以平台盈虧展示</span></th>
                  <th class="th-link th-rtp" @click="scrollToDesc('desc-electronic-rtp')">RTP</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td class="val-income">{{ fmtIncome(reportData.electronic.total_bet) }}</td>
                  <td class="val-expense">{{ fmtExpense(reportData.electronic.total_win) }}</td>
                  <td class="val-expense">{{ fmtExpense(reportData.electronic.lottery) }}</td>
                  <td class="val-expense">{{ fmtExpense(reportData.electronic.reverse_water_pool) }}</td>
                  <td :class="['td-player-diff', profitClass(-reportData.electronic.player_diff)]">{{ fmtNumSign(-reportData.electronic.player_diff) }}</td>
                  <td :class="['td-rtp', rtpClass(reportData.electronic.rtp)]">{{ fmtPct(reportData.electronic.rtp) }}</td>
                </tr>
              </tbody>
            </table>
          </a-card>

          <!-- 4. 實體機台匯總 -->
          <a-card class="section-card">
            <template #title><span class="section-title-link" @click="scrollToDesc('desc-machine')">實體機台匯總</span></template>
            <table class="report-table">
              <thead>
                <tr>
                  <th class="th-link" @click="scrollToDesc('desc-machine-up')">機台總上分</th>
                  <th class="th-link" @click="scrollToDesc('desc-machine-down')">機台總下分</th>
                  <th class="th-link" @click="scrollToDesc('desc-machine-subtotal')">上下點小計</th>
                  <th class="th-link" @click="scrollToDesc('desc-machine-lottery')">機台彩金</th>
                  <th class="th-link" @click="scrollToDesc('desc-machine-profit')">機台總盈虧</th>
                  <th class="th-link th-rtp" @click="scrollToDesc('desc-machine-rtp')">RTP</th>
                  <th class="th-link" @click="scrollToDesc('desc-machine-reverse-water')">返水<span class="note-small">含未領取</span></th>
                  <th class="th-link" @click="scrollToDesc('desc-machine-children-cashback')">推廣紅利<span class="note-small">含未領取</span></th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td class="val-income">{{ fmtIncome(reportData.machine.up_point) }}</td>
                  <td class="val-expense">{{ fmtExpense(reportData.machine.down_point) }}</td>
                  <td :class="profitClass(reportData.machine.subtotal)">{{ fmtNumSign(reportData.machine.subtotal) }}</td>
                  <td class="val-expense">{{ fmtExpense(reportData.machine.lottery) }}</td>
                  <td :class="profitClass(reportData.machine.total_profit)">{{ fmtNumSign(reportData.machine.total_profit) }}</td>
                  <td :class="['td-rtp', rtpClass(reportData.machine.rtp)]">{{ fmtPct(reportData.machine.rtp) }}</td>
                  <td class="val-expense">{{ fmtExpense(reportData.machine.reverse_water_pool) }}</td>
                  <td class="val-expense">{{ fmtExpense(reportData.machine.children_cashback) }}</td>
                </tr>
              </tbody>
            </table>
          </a-card>

          <!-- 5. 斯洛（機台）按類別 -->
          <a-card class="section-card">
            <template #title><span class="section-title-link" @click="scrollToDesc('desc-slot')">五、斯洛（機台）— 按類別</span></template>
            <div v-if="!reportData.slot || reportData.slot.length === 0" style="color:#8c8c8c;padding:8px 0;">暫無數據</div>
            <table v-else class="report-table">
              <thead>
                <tr>
                  <th>機台類別</th>
                  <th class="th-link" @click="scrollToDesc('desc-slot-up')">總上分</th>
                  <th class="th-link" @click="scrollToDesc('desc-slot-down')">總下分</th>
                  <th class="th-link" @click="scrollToDesc('desc-slot-subtotal')">上下點小計</th>
                  <th class="th-link" @click="scrollToDesc('desc-slot-lottery')">彩金</th>
                  <th class="th-link" @click="scrollToDesc('desc-slot-profit')">總盈虧</th>
                  <th class="th-link th-rtp" @click="scrollToDesc('desc-slot-updown-rtp')">RTP</th>
                  <th class="th-link" @click="scrollToDesc('desc-slot-pressure')">總押分</th>
                  <th class="th-link" @click="scrollToDesc('desc-slot-score')">總得分</th>
                  <th class="th-link" @click="scrollToDesc('desc-slot-press-profit')">押得盈虧</th>
                  <th class="th-link th-rtp" @click="scrollToDesc('desc-slot-press-rtp')">押得RTP</th>
                  <th class="th-link" @click="scrollToDesc('desc-slot-reverse-water')">返水<span class="note-small">含未領取</span></th>
                  <th class="th-link" @click="scrollToDesc('desc-slot-children-cashback')">推廣紅利<span class="note-small">含未領取</span></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in reportData.slot" :key="row.cate_id">
                  <td class="item-label">{{ row.cate_name }}</td>
                  <td class="val-income">{{ fmtIncome(row.up_point) }}</td>
                  <td class="val-expense">{{ fmtExpense(row.down_point) }}</td>
                  <td :class="profitClass(row.subtotal)">{{ fmtNumSign(row.subtotal) }}</td>
                  <td class="val-expense">{{ fmtExpense(row.lottery) }}</td>
                  <td :class="profitClass(row.total_profit)">{{ fmtNumSign(row.total_profit) }}</td>
                  <td :class="['td-rtp', rtpClass(row.rtp)]">{{ fmtPct(row.rtp) }}</td>
                  <td>{{ fmtNum(row.pressure) }}</td>
                  <td>{{ fmtNum(row.score) }}</td>
                  <td :class="profitClass(row.press_score_profit)">{{ fmtNumSign(row.press_score_profit) }}</td>
                  <td :class="['td-rtp', rtpClass(row.press_score_rtp)]">{{ fmtPct(row.press_score_rtp) }}</td>
                  <td class="val-expense">{{ fmtExpense(row.reverse_water_pool) }}</td>
                  <td class="val-expense">{{ fmtExpense(row.children_cashback) }}</td>
                </tr>
              </tbody>
              <tfoot v-if="slotTotal">
                <tr class="total-row">
                  <td class="item-label total-label">合計</td>
                  <td class="val-income">{{ fmtIncome(slotTotal.up_point) }}</td>
                  <td class="val-expense">{{ fmtExpense(slotTotal.down_point) }}</td>
                  <td :class="profitClass(slotTotal.subtotal)">{{ fmtNumSign(slotTotal.subtotal) }}</td>
                  <td class="val-expense">{{ fmtExpense(slotTotal.lottery) }}</td>
                  <td :class="profitClass(slotTotal.total_profit)">{{ fmtNumSign(slotTotal.total_profit) }}</td>
                  <td :class="['td-rtp', rtpClass(slotTotal.rtp)]">{{ fmtPct(slotTotal.rtp) }}</td>
                  <td>{{ fmtNum(slotTotal.pressure) }}</td>
                  <td>{{ fmtNum(slotTotal.score) }}</td>
                  <td :class="profitClass(slotTotal.press_score_profit)">{{ fmtNumSign(slotTotal.press_score_profit) }}</td>
                  <td :class="['td-rtp', rtpClass(slotTotal.press_score_rtp)]">{{ fmtPct(slotTotal.press_score_rtp) }}</td>
                  <td class="val-expense">{{ fmtExpense(slotTotal.reverse_water_pool) }}</td>
                  <td class="val-expense">{{ fmtExpense(slotTotal.children_cashback) }}</td>
                </tr>
              </tfoot>
            </table>
          </a-card>

          <!-- 6. 鋼珠（機台）按類別 -->
          <a-card class="section-card">
            <template #title><span class="section-title-link" @click="scrollToDesc('desc-steel-ball')">六、鋼珠（機台）— 按類別</span></template>
            <div v-if="!reportData.steel_ball || reportData.steel_ball.length === 0" style="color:#8c8c8c;padding:8px 0;">暫無數據</div>
            <table v-else class="report-table">
              <thead>
                <tr>
                  <th>機台類別</th>
                  <th class="th-link" @click="scrollToDesc('desc-steel-ball-up')">總上分</th>
                  <th class="th-link" @click="scrollToDesc('desc-steel-ball-down')">總下分</th>
                  <th class="th-link" @click="scrollToDesc('desc-steel-ball-subtotal')">上下點小計</th>
                  <th class="th-link" @click="scrollToDesc('desc-steel-ball-lottery')">彩金</th>
                  <th class="th-link" @click="scrollToDesc('desc-steel-ball-profit')">總盈虧</th>
                  <th class="th-link th-rtp" @click="scrollToDesc('desc-steel-ball-rtp')">RTP</th>
                  <th class="th-link" @click="scrollToDesc('desc-steel-ball-ball-count')">得珠數</th>
                  <th class="th-link" @click="scrollToDesc('desc-steel-ball-reverse-water')">返水<span class="note-small">含未領取</span></th>
                  <th class="th-link" @click="scrollToDesc('desc-steel-ball-children-cashback')">推廣紅利<span class="note-small">含未領取</span></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in reportData.steel_ball" :key="row.cate_id">
                  <td class="item-label">{{ row.cate_name }}</td>
                  <td class="val-income">{{ fmtIncome(row.up_point) }}</td>
                  <td class="val-expense">{{ fmtExpense(row.down_point) }}</td>
                  <td :class="profitClass(row.subtotal)">{{ fmtNumSign(row.subtotal) }}</td>
                  <td class="val-expense">{{ fmtExpense(row.lottery) }}</td>
                  <td :class="profitClass(row.total_profit)">{{ fmtNumSign(row.total_profit) }}</td>
                  <td :class="['td-rtp', rtpClass(row.rtp)]">{{ fmtPct(row.rtp) }}</td>
                  <td>
                    <a v-if="row.ball_count > 0" class="val-link" @click="showLotteryDetail(row.cate_id, row.cate_name)">{{ fmtNum(row.ball_count) }}</a>
                    <span v-else>{{ fmtNum(row.ball_count) }}</span>
                  </td>
                  <td class="val-expense">{{ fmtExpense(row.reverse_water_pool) }}</td>
                  <td class="val-expense">{{ fmtExpense(row.children_cashback) }}</td>
                </tr>
              </tbody>
              <tfoot v-if="steelBallTotal">
                <tr class="total-row">
                  <td class="item-label total-label">合計</td>
                  <td class="val-income">{{ fmtIncome(steelBallTotal.up_point) }}</td>
                  <td class="val-expense">{{ fmtExpense(steelBallTotal.down_point) }}</td>
                  <td :class="profitClass(steelBallTotal.subtotal)">{{ fmtNumSign(steelBallTotal.subtotal) }}</td>
                  <td class="val-expense">{{ fmtExpense(steelBallTotal.lottery) }}</td>
                  <td :class="profitClass(steelBallTotal.total_profit)">{{ fmtNumSign(steelBallTotal.total_profit) }}</td>
                  <td :class="['td-rtp', rtpClass(steelBallTotal.rtp)]">{{ fmtPct(steelBallTotal.rtp) }}</td>
                  <td>
                    <a v-if="steelBallTotal.ball_count > 0" class="val-link" @click="showLotteryDetail(null, '全部鋼珠類別')">{{ fmtNum(steelBallTotal.ball_count) }}</a>
                    <span v-else>{{ fmtNum(steelBallTotal.ball_count) }}</span>
                  </td>
                  <td class="val-expense">{{ fmtExpense(steelBallTotal.reverse_water_pool) }}</td>
                  <td class="val-expense">{{ fmtExpense(steelBallTotal.children_cashback) }}</td>
                </tr>
              </tfoot>
            </table>
          </a-card>
        </div><!-- /v-else-if reportData -->

        <!-- 空狀態 -->
        <div v-else-if="searched" style="text-align: center; padding: 60px;">
          <a-empty description="暫無數據" />
        </div>

      </div><!-- /finance-summary -->
      </div><!-- /pfs-result-wrap -->

      <!-- 右側：常駐說明面板 -->
      <div class="pfs-desc-panel">
        <div class="desc-panel-title">報表說明 <span style="font-size:10px;font-weight:400;color:#8c8c8c">（點擊欄位標題定位）</span></div>
        <div class="pfs-desc-content">

          <!-- 一、總覽 -->
          <div class="tab2-desc-block" id="desc-overview">
            <div class="tab2-desc-block-title">一、總覽</div>
            <div class="tab2-desc-text">彙總玩家查詢期間的資金流入與流出。</div>
          </div>
          <div class="desc-item" id="desc-overview-total-in" :class="{ 'desc-item-active': activeDescId === 'desc-overview-total-in' }">
            <div class="desc-item-name">總入</div>
            <div class="desc-item-body">= 開分 + 開票<br>
              <b>開分</b>：人工開分（type=6）＋儲值機儲值（type=23）。<br>
              <b>開票</b>：玩家持有的開分券出票額（有效狀態）。<br>
              <span class="desc-source">player_delivery_record / ticket_record</span>
            </div>
          </div>
          <div class="desc-item" id="desc-overview-total-out" :class="{ 'desc-item-active': activeDescId === 'desc-overview-total-out' }">
            <div class="desc-item-name">總出</div>
            <div class="desc-item-body">= 洗分 + 核銷<br>
              <b>洗分</b>：玩家錢包 channel_withdrawal。<br>
              <b>核銷</b>：玩家票後台核銷（status=2）。<br>
              <span class="desc-source">player_delivery_record / ticket_record</span>
            </div>
          </div>
          <div class="desc-item" id="desc-overview-profit" :class="{ 'desc-item-active': activeDescId === 'desc-overview-profit' }">
            <div class="desc-item-name">利潤</div>
            <div class="desc-item-body">= 總入 - 總出<br>正值表示玩家投入多於領回（平台盈利）。</div>
          </div>
          <div class="desc-item" id="desc-overview-lottery" :class="{ 'desc-item-active': activeDescId === 'desc-overview-lottery' }">
            <div class="desc-item-name">總彩金</div>
            <div class="desc-item-body">= 電子彩金 + 鋼珠彩金 + 斯洛彩金<br>
              ⚠️ 電子彩金僅含近 3 個月數據，機台彩金為完整時間範圍，查詢超過 3 個月時兩者口徑不一致。<br>
              <span class="desc-source">player_lottery_record status=COMPLETE</span>
            </div>
          </div>
          <div class="desc-item" id="desc-overview-unredeemed" :class="{ 'desc-item-active': activeDescId === 'desc-overview-unredeemed' }">
            <div class="desc-item-name">未核銷</div>
            <div class="desc-item-body">= 出卷 − 後台核銷 − 機台核銷 − 已拆分/已合併<br>玩家持有但尚未核銷的洗分票金額。跨期核銷會產生負數。</div>
          </div>
          <div class="desc-item" id="desc-overview-rtp" :class="{ 'desc-item-active': activeDescId === 'desc-overview-rtp' }">
            <div class="desc-item-name">RTP</div>
            <div class="desc-item-body">= 總出 ÷ 總入 × 100%<br>越高代表玩家回吐率越高。</div>
          </div>

          <a-divider style="margin:8px 0" />

          <!-- 二、贈點與福利明細 -->
          <div class="tab2-desc-block" id="desc-welfare">
            <div class="tab2-desc-block-title">二、贈點與福利明細</div>
            <div class="tab2-desc-text">平台主動向玩家錢包發放的福利點數。</div>
          </div>
          <div class="desc-item" id="desc-welfare-vip-birthday" :class="{ 'desc-item-active': activeDescId === 'desc-welfare-vip-birthday' }">
            <div class="desc-item-name">VIP生日禮</div>
            <div class="desc-item-body">生日月自動發放，每年一次。<br><span class="desc-source">type=34</span></div>
          </div>
          <div class="desc-item" id="desc-welfare-vip-upgrade" :class="{ 'desc-item-active': activeDescId === 'desc-welfare-vip-upgrade' }">
            <div class="desc-item-name">VIP升級禮</div>
            <div class="desc-item-body">首次升至指定 VIP 等級時觸發，每等級限一次。<br><span class="desc-source">type=35</span></div>
          </div>
          <div class="desc-item" id="desc-welfare-vip-daily" :class="{ 'desc-item-active': activeDescId === 'desc-welfare-vip-daily' }">
            <div class="desc-item-name">VIP每日登陸獎</div>
            <div class="desc-item-body">玩家登入時自動觸發，每自然日限一次。<br><span class="desc-source">type=37</span></div>
          </div>
          <div class="desc-item" id="desc-welfare-activity-give" :class="{ 'desc-item-active': activeDescId === 'desc-welfare-activity-give' }">
            <div class="desc-item-name">總外贈點</div>
            <div class="desc-item-body">後台管理員手動發放。<br><span class="desc-source">type=38</span></div>
          </div>
          <div class="desc-item" id="desc-welfare-experience" :class="{ 'desc-item-active': activeDescId === 'desc-welfare-experience' }">
            <div class="desc-item-name">體驗券</div>
            <div class="desc-item-body">發放給玩家的體驗券分數。<br><span class="desc-source">ticket_record TYPE_EXPERIENCE</span></div>
          </div>
          <div class="desc-item" id="desc-welfare-welfare" :class="{ 'desc-item-active': activeDescId === 'desc-welfare-welfare' }">
            <div class="desc-item-name">福利券</div>
            <div class="desc-item-body">發放給玩家的福利券分數。<br><span class="desc-source">ticket_record TYPE_WELFARE</span></div>
          </div>
          <div class="desc-item" id="desc-welfare-lottery-ticket" :class="{ 'desc-item-active': activeDescId === 'desc-welfare-lottery-ticket' }">
            <div class="desc-item-name">摸彩獎</div>
            <div class="desc-item-body">玩家使用摸獎券抽獎命中後發放。<br><span class="desc-source">type=33</span></div>
          </div>
          <div class="desc-item" id="desc-welfare-red-packet" :class="{ 'desc-item-active': activeDescId === 'desc-welfare-red-packet' }">
            <div class="desc-item-name">紅包牆獎勵</div>
            <div class="desc-item-body">玩家在紅包牆活動中領取紅包。<br><span class="desc-source">type=41</span></div>
          </div>
          <div class="desc-item" id="desc-welfare-reverse-water" :class="{ 'desc-item-active': activeDescId === 'desc-welfare-reverse-water' }">
            <div class="desc-item-name">返水</div>
            <div class="desc-item-body">依 VIP 返水比例計算（電子+機台合計）。<br><span class="desc-source">play_game_record + player_game_log cashback_amount</span></div>
          </div>
          <div class="desc-item" id="desc-welfare-children-cashback" :class="{ 'desc-item-active': activeDescId === 'desc-welfare-children-cashback' }">
            <div class="desc-item-name">推廣紅利</div>
            <div class="desc-item-body">玩家下注時累積給其上級推廣人的紅利（電子+機台合計）。<br><span class="desc-source">play_game_record + player_game_log parent_cashback_amount</span></div>
          </div>
          <div class="desc-item" id="desc-welfare-subtotal" :class="{ 'desc-item-active': activeDescId === 'desc-welfare-subtotal' }">
            <div class="desc-item-name">小計</div>
            <div class="desc-item-body">= 所有福利類別合計，代表玩家當期收到的總福利。</div>
          </div>

          <a-divider style="margin:8px 0" />

          <!-- 三、電子遊戲 -->
          <div class="tab2-desc-block" id="desc-electronic">
            <div class="tab2-desc-block-title">三、電子遊戲</div>
            <div class="tab2-desc-text">統計玩家線上電子遊戲平台已結算的投注與贏分。<br><span class="desc-source">play_game_record settlement_status=SETTLED</span></div>
          </div>
          <div class="desc-item" id="desc-electronic-bet" :class="{ 'desc-item-active': activeDescId === 'desc-electronic-bet' }">
            <div class="desc-item-name">電子總押注</div>
            <div class="desc-item-body">= SUM(bet)，玩家全部押注金額（已結算局）。</div>
          </div>
          <div class="desc-item" id="desc-electronic-win" :class="{ 'desc-item-active': activeDescId === 'desc-electronic-win' }">
            <div class="desc-item-name">電子總贏分</div>
            <div class="desc-item-body">= SUM(win)，玩家贏得的總點數。</div>
          </div>
          <div class="desc-item" id="desc-electronic-diff" :class="{ 'desc-item-active': activeDescId === 'desc-electronic-diff' }">
            <div class="desc-item-name">玩家輸贏</div>
            <div class="desc-item-body">= SUM(diff) = 總贏分 - 總押注<br>正值 = 玩家盈利，負值 = 玩家虧損。<br>此欄以平台盈虧展示（方向相反）。</div>
          </div>
          <div class="desc-item" id="desc-electronic-lottery" :class="{ 'desc-item-active': activeDescId === 'desc-electronic-lottery' }">
            <div class="desc-item-name">電子彩金</div>
            <div class="desc-item-body">電子遊戲 Jackpot 發放金額。<br><span class="desc-source">player_lottery_record source IN (GAME, MANUAL)</span></div>
          </div>
          <div class="desc-item" id="desc-electronic-rtp" :class="{ 'desc-item-active': activeDescId === 'desc-electronic-rtp' }">
            <div class="desc-item-name">RTP</div>
            <div class="desc-item-body">= 總贏分 ÷ 總押注 × 100%</div>
          </div>
          <div class="desc-item" id="desc-electronic-reverse-water" :class="{ 'desc-item-active': activeDescId === 'desc-electronic-reverse-water' }">
            <div class="desc-item-name">返水</div>
            <div class="desc-item-body">依 VIP 返水比例計算的電子遊戲返水。<br><span class="desc-source">play_game_record cashback_amount</span></div>
          </div>

          <a-divider style="margin:8px 0" />

          <!-- 四、實體機台匯總 -->
          <div class="tab2-desc-block" id="desc-machine">
            <div class="tab2-desc-block-title">四、實體機台匯總</div>
            <div class="tab2-desc-text">斯洛與鋼珠機台合計，以玩家帳號上下點紀錄為準。</div>
          </div>
          <div class="desc-item" id="desc-machine-up" :class="{ 'desc-item-active': activeDescId === 'desc-machine-up' }">
            <div class="desc-item-name">機台總上分</div>
            <div class="desc-item-body">= 斯洛總上點 + 鋼珠總上點<br>玩家充入所有機台的總點數。</div>
          </div>
          <div class="desc-item" id="desc-machine-down" :class="{ 'desc-item-active': activeDescId === 'desc-machine-down' }">
            <div class="desc-item-name">機台總下分</div>
            <div class="desc-item-body">= 斯洛總下點 + 鋼珠總下點<br>玩家取出所有機台的總點數。</div>
          </div>
          <div class="desc-item" id="desc-machine-subtotal" :class="{ 'desc-item-active': activeDescId === 'desc-machine-subtotal' }">
            <div class="desc-item-name">上下點小計</div>
            <div class="desc-item-body">= 機台總上分 - 機台總下分<br>正值 = 平台盈利，負值 = 平台虧損。</div>
          </div>
          <div class="desc-item" id="desc-machine-lottery" :class="{ 'desc-item-active': activeDescId === 'desc-machine-lottery' }">
            <div class="desc-item-name">機台彩金</div>
            <div class="desc-item-body">= 斯洛彩金 + 鋼珠彩金<br><span class="desc-source">player_lottery_record status=COMPLETE</span></div>
          </div>
          <div class="desc-item" id="desc-machine-profit" :class="{ 'desc-item-active': activeDescId === 'desc-machine-profit' }">
            <div class="desc-item-name">機台總盈虧</div>
            <div class="desc-item-body">= 上下點小計 - 機台彩金 - 返水 - 推廣紅利</div>
          </div>
          <div class="desc-item" id="desc-machine-rtp" :class="{ 'desc-item-active': activeDescId === 'desc-machine-rtp' }">
            <div class="desc-item-name">RTP</div>
            <div class="desc-item-body">= 機台總下分 ÷ 機台總上分 × 100%</div>
          </div>
          <div class="desc-item" id="desc-machine-reverse-water" :class="{ 'desc-item-active': activeDescId === 'desc-machine-reverse-water' }">
            <div class="desc-item-name">返水</div>
            <div class="desc-item-body">= 斯洛返水 + 鋼珠返水（含未領取）。<br><span class="desc-source">player_game_log cashback_amount</span></div>
          </div>
          <div class="desc-item" id="desc-machine-children-cashback" :class="{ 'desc-item-active': activeDescId === 'desc-machine-children-cashback' }">
            <div class="desc-item-name">推廣紅利</div>
            <div class="desc-item-body">= 斯洛推廣紅利 + 鋼珠推廣紅利（含未領取）。<br><span class="desc-source">player_game_log parent_cashback_amount</span></div>
          </div>

          <a-divider style="margin:8px 0" />

          <!-- 五、斯洛 -->
          <div class="tab2-desc-block" id="desc-slot">
            <div class="tab2-desc-block-title">五、斯洛（機台）</div>
            <div class="tab2-desc-text">玩家透過帳號操作的線上斯洛機台數據。<br><span class="desc-source">player_game_log WHERE player_id=玩家ID AND machine.type=SLOT</span></div>
          </div>
          <div class="desc-item" id="desc-slot-up" :class="{ 'desc-item-active': activeDescId === 'desc-slot-up' }">
            <div class="desc-item-name">斯洛總上點</div>
            <div class="desc-item-body">= SUM(ABS(game_amount)) WHERE action=ACTION_OPEN<br>玩家充入機台的總點數。</div>
          </div>
          <div class="desc-item" id="desc-slot-down" :class="{ 'desc-item-active': activeDescId === 'desc-slot-down' }">
            <div class="desc-item-name">斯洛總下點</div>
            <div class="desc-item-body">= SUM(ABS(game_amount)) WHERE action≠ACTION_OPEN<br>玩家取出機台的總點數。</div>
          </div>
          <div class="desc-item" id="desc-slot-subtotal" :class="{ 'desc-item-active': activeDescId === 'desc-slot-subtotal' }">
            <div class="desc-item-name">上下點小計</div>
            <div class="desc-item-body">= 總上點 - 總下點<br>正值 = 平台盈利，負值 = 平台虧損。</div>
          </div>
          <div class="desc-item" id="desc-slot-lottery" :class="{ 'desc-item-active': activeDescId === 'desc-slot-lottery' }">
            <div class="desc-item-name">斯洛彩金</div>
            <div class="desc-item-body">斯洛機台 Jackpot 發放金額。<br><span class="desc-source">player_lottery_record game_type=SLOT status=COMPLETE</span></div>
          </div>
          <div class="desc-item" id="desc-slot-profit" :class="{ 'desc-item-active': activeDescId === 'desc-slot-profit' }">
            <div class="desc-item-name">總盈虧</div>
            <div class="desc-item-body">= 上下點小計 - 彩金 - 返水 - 推廣紅利</div>
          </div>
          <div class="desc-item" id="desc-slot-updown-rtp" :class="{ 'desc-item-active': activeDescId === 'desc-slot-updown-rtp' }">
            <div class="desc-item-name">上下點RTP</div>
            <div class="desc-item-body">= 總下點 ÷ 總上點 × 100%</div>
          </div>
          <div class="desc-item" id="desc-slot-pressure" :class="{ 'desc-item-active': activeDescId === 'desc-slot-pressure' }">
            <div class="desc-item-name">斯洛總押分</div>
            <div class="desc-item-body">= SUM(pressure)，機台對玩家押入的分數。</div>
          </div>
          <div class="desc-item" id="desc-slot-score" :class="{ 'desc-item-active': activeDescId === 'desc-slot-score' }">
            <div class="desc-item-name">斯洛總得分</div>
            <div class="desc-item-body">= SUM(score)，玩家在押分機制下所贏得的分數。</div>
          </div>
          <div class="desc-item" id="desc-slot-press-profit" :class="{ 'desc-item-active': activeDescId === 'desc-slot-press-profit' }">
            <div class="desc-item-name">押得總盈虧</div>
            <div class="desc-item-body">= 總得分 - 總押分<br>正值 = 玩家盈利。</div>
          </div>
          <div class="desc-item" id="desc-slot-press-rtp" :class="{ 'desc-item-active': activeDescId === 'desc-slot-press-rtp' }">
            <div class="desc-item-name">押得RTP</div>
            <div class="desc-item-body">= 總得分 ÷ 總押分 × 100%</div>
          </div>
          <div class="desc-item" id="desc-slot-reverse-water" :class="{ 'desc-item-active': activeDescId === 'desc-slot-reverse-water' }">
            <div class="desc-item-name">返水</div>
            <div class="desc-item-body">依 VIP 返水比例計算。<br><span class="desc-source">player_game_log cashback_amount</span></div>
          </div>
          <div class="desc-item" id="desc-slot-children-cashback" :class="{ 'desc-item-active': activeDescId === 'desc-slot-children-cashback' }">
            <div class="desc-item-name">推廣紅利</div>
            <div class="desc-item-body">累積給玩家上級推廣人的紅利。<br><span class="desc-source">player_game_log parent_cashback_amount</span></div>
          </div>

          <a-divider style="margin:8px 0" />

          <!-- 六、鋼珠 -->
          <div class="tab2-desc-block" id="desc-steel-ball">
            <div class="tab2-desc-block-title">六、鋼珠（機台）</div>
            <div class="tab2-desc-text">玩家透過帳號操作的線上鋼珠機台數據。<br><span class="desc-source">player_game_log WHERE player_id=玩家ID AND machine.type=STEEL_BALL</span></div>
          </div>
          <div class="desc-item" id="desc-steel-ball-up" :class="{ 'desc-item-active': activeDescId === 'desc-steel-ball-up' }">
            <div class="desc-item-name">鋼珠總上點</div>
            <div class="desc-item-body">= SUM(ABS(game_amount)) WHERE action=ACTION_OPEN</div>
          </div>
          <div class="desc-item" id="desc-steel-ball-down" :class="{ 'desc-item-active': activeDescId === 'desc-steel-ball-down' }">
            <div class="desc-item-name">鋼珠總下點</div>
            <div class="desc-item-body">= SUM(ABS(game_amount)) WHERE action≠ACTION_OPEN</div>
          </div>
          <div class="desc-item" id="desc-steel-ball-subtotal" :class="{ 'desc-item-active': activeDescId === 'desc-steel-ball-subtotal' }">
            <div class="desc-item-name">上下點小計</div>
            <div class="desc-item-body">= 總上點 - 總下點</div>
          </div>
          <div class="desc-item" id="desc-steel-ball-lottery" :class="{ 'desc-item-active': activeDescId === 'desc-steel-ball-lottery' }">
            <div class="desc-item-name">鋼珠彩金</div>
            <div class="desc-item-body"><span class="desc-source">player_lottery_record game_type=STEEL_BALL status=COMPLETE</span></div>
          </div>
          <div class="desc-item" id="desc-steel-ball-profit" :class="{ 'desc-item-active': activeDescId === 'desc-steel-ball-profit' }">
            <div class="desc-item-name">鋼珠總盈虧</div>
            <div class="desc-item-body">= 上下點小計 - 彩金 - 返水 - 推廣紅利</div>
          </div>
          <div class="desc-item" id="desc-steel-ball-rtp" :class="{ 'desc-item-active': activeDescId === 'desc-steel-ball-rtp' }">
            <div class="desc-item-name">RTP</div>
            <div class="desc-item-body">= 總下點 ÷ 總上點 × 100%</div>
          </div>
          <div class="desc-item" id="desc-steel-ball-ball-count" :class="{ 'desc-item-active': activeDescId === 'desc-steel-ball-ball-count' }">
            <div class="desc-item-name">得珠數</div>
            <div class="desc-item-body">玩家在該類別鋼珠機台中獎的珠數合計。<br><span class="desc-source">machine_lottery_record lottery_win（machine.type=STEEL_BALL）</span></div>
          </div>
          <div class="desc-item" id="desc-steel-ball-reverse-water" :class="{ 'desc-item-active': activeDescId === 'desc-steel-ball-reverse-water' }">
            <div class="desc-item-name">返水</div>
            <div class="desc-item-body"><span class="desc-source">player_game_log cashback_amount</span></div>
          </div>
          <div class="desc-item" id="desc-steel-ball-children-cashback" :class="{ 'desc-item-active': activeDescId === 'desc-steel-ball-children-cashback' }">
            <div class="desc-item-name">推廣紅利</div>
            <div class="desc-item-body"><span class="desc-source">player_game_log parent_cashback_amount</span></div>
          </div>

        </div><!-- /pfs-desc-content -->
      </div><!-- /pfs-desc-panel -->

    </div><!-- /pfs-main -->
  </div><!-- /pfs-wrap -->

  <!-- 大賞記錄 Modal（按機台可展開） -->
  <a-modal
    v-model:visible="lotteryDetailVisible"
    :title="lotteryDetailCateName + ' — 遊戲記錄'"
    width="85%"
    :footer="null"
    destroy-on-close
  >
    <a-spin :spinning="lotteryDetailLoading">
      <div v-if="lotteryDetailData">
        <table class="report-table">
          <thead>
            <tr>
              <th style="width:28px;"></th>
              <th>機台</th>
              <th>編號</th>
              <th>總上分</th>
              <th>總下分</th>
              <th>中獎次數</th>
              <th>總珠數</th>
              <th>首次上分時間</th>
              <th>最後下分時間</th>
            </tr>
          </thead>
          <tbody>
            <template v-for="r in lotteryDetailData.lottery_records" :key="r.machine_id">
              <!-- 機台彙總行 -->
              <tr class="machine-summary-row" @click="toggleMachine(r.machine_id)">
                <td style="text-align:center;color:#1677ff;font-size:12px;">
                  {{ expandedMachines[r.machine_id] ? '▼' : '▶' }}
                </td>
                <td>{{ r.machine_name || '-' }}</td>
                <td style="font-size:11px;color:#8c8c8c;">{{ r.machine_code }}</td>
                <td class="val-income">{{ fmtNum(r.total_up) }}</td>
                <td class="val-expense">{{ fmtNum(r.total_down) }}</td>
                <td>{{ r.lottery_count }}</td>
                <td class="val-income" style="font-weight:700;">{{ fmtNum(r.total_lottery_win) }}</td>
                <td style="white-space:nowrap;font-size:12px;">{{ r.first_up_at || '-' }}</td>
                <td style="white-space:nowrap;font-size:12px;">{{ r.last_down_at || '-' }}</td>
              </tr>
              <!-- 展開明細行：合併時間軸 -->
              <tr v-if="expandedMachines[r.machine_id]" class="detail-expand-row">
                <td colspan="9" style="padding:0;">
                  <table class="detail-sub-table timeline-table">
                    <thead>
                      <tr>
                        <th style="width:160px;">時間</th>
                        <th style="width:60px;">類型</th>
                        <th style="width:90px;">金額/珠數</th>
                        <th>備注</th>
                        <th style="width:50px;">日志</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="ev in mergedTimeline(r)" :key="ev.uid"
                          :class="'timeline-row-' + ev.type">
                        <td style="white-space:nowrap;font-size:12px;">
                          {{ ev.start_at || ev.created_at }}
                          <span v-if="ev.type === 'lottery'" class="note-small">~ {{ ev.end_at }}</span>
                        </td>
                        <td>
                          <span :class="'timeline-tag timeline-tag-' + ev.type">
                            {{ ev.type === 'up' ? '上分' : ev.type === 'down' ? '下分' : ev.type === 'leave' ? '棄台' : '中獎' }}
                          </span>
                        </td>
                        <td :class="ev.type === 'down' || ev.type === 'leave' ? 'val-expense' : 'val-income'">
                          {{ ev.type === 'up' ? '+' : (ev.type === 'down' || ev.type === 'leave') ? '-' : '' }}{{ fmtNum(ev.amount || ev.lottery_win) }}
                        </td>
                        <td style="font-size:11px;color:#8c8c8c;">
                          <span v-if="ev.type === 'lottery'"
                            class="detail-win-anchor" style="cursor:pointer;"
                            :title="'點擊在控制日志中定位得分=' + ev.lottery_win"
                            @click.stop="showCtrlLog(r.machine_id, r.machine_code, ev.start_at, ev.end_at, ev.lottery_win)">
                            點擊定位控制日志
                          </span>
                        </td>
                        <td>
                          <a-button v-if="ev.type === 'lottery'" size="small" type="link"
                            style="padding:0;font-size:12px;"
                            @click.stop="showCtrlLog(r.machine_id, r.machine_code, ev.start_at, ev.end_at, ev.lottery_win)">
                            日志
                          </a-button>
                        </td>
                      </tr>
                      <tr v-if="mergedTimeline(r).length === 0">
                        <td colspan="5" style="text-align:center;color:#8c8c8c;padding:12px;">暫無記錄</td>
                      </tr>
                    </tbody>
                  </table>
                </td>
              </tr>
            </template>
            <tr v-if="!lotteryDetailData.lottery_records || lotteryDetailData.lottery_records.length === 0">
              <td colspan="9" style="text-align:center;color:#8c8c8c;padding:12px;">暫無遊戲記錄</td>
            </tr>
            <!-- 合計行 -->
            <tr v-if="lotteryDetailData.lottery_records && lotteryDetailData.lottery_records.length > 0"
                class="lottery-total-row">
              <td></td>
              <td style="font-weight:700;">合計</td>
              <td></td>
              <td class="val-income" style="font-weight:700;">{{ fmtNum(lotteryDetailData.lottery_records.reduce((s,r) => s + (r.total_up||0), 0)) }}</td>
              <td class="val-expense" style="font-weight:700;">{{ fmtNum(lotteryDetailData.lottery_records.reduce((s,r) => s + (r.total_down||0), 0)) }}</td>
              <td style="font-weight:700;">{{ lotteryDetailData.lottery_records.reduce((s,r) => s + (r.lottery_count||0), 0) }}</td>
              <td class="val-income" style="font-weight:700;">{{ fmtNum(lotteryDetailData.lottery_records.reduce((s,r) => s + (r.total_lottery_win||0), 0)) }}</td>
              <td></td>
              <td></td>
            </tr>
          </tbody>
        </table>
      </div>
    </a-spin>
  </a-modal>

  <!-- 控制日志 Modal -->
  <a-modal
    v-model:visible="ctrlLogVisible"
    :title="ctrlLogTitle"
    width="80%"
    :footer="null"
    destroy-on-close
  >
    <a-spin :spinning="ctrlLogLoading">
      <div v-if="ctrlLogData" ref="ctrlLogWrap">
        <div style="overflow-x:auto;">
          <table class="ctrl-log-table">
            <colgroup>
              <col style="width:158px">
              <col style="width:58px">
              <col style="width:120px">
              <col style="width:200px">
              <col>
            </colgroup>
            <thead>
              <tr>
                <th>時間</th>
                <th>方向</th>
                <th>指令</th>
                <th>說明</th>
                <th>機台狀態</th>
              </tr>
            </thead>
            <tbody>
              <!-- 預覽模式：開始10筆 + "..." + 結束10筆 -->
              <template v-if="ctrlLogData.mode === 'preview'">
                <tr v-for="(r, idx) in ctrlLogData.start_logs" :key="'s'+idx"
                  :id="'ctrl-row-' + idx" :class="ctrlLogRowClass(r)">
                  <td class="ctrl-cell-time">{{ r.datetime }}</td>
                  <td class="ctrl-cell-dir">
                    <a-tag :color="r.log_direction === 'send' ? 'blue' : 'green'" style="margin:0;font-size:11px;">
                      {{ r.log_direction === 'send' ? '送出' : '回傳' }}
                    </a-tag>
                  </td>
                  <td class="ctrl-cell-action">
                    <a-tag color="orange" style="margin:0;font-size:11px;white-space:normal;word-break:break-all;">{{ r.action_label || r.action }}</a-tag>
                  </td>
                  <td class="ctrl-cell-desc" v-html="fmtActionDesc(r.action_desc)"></td>
                  <td class="ctrl-cell-state">
                    <span v-for="(sv, sk) in parseMachineState(r.machine_state)" :key="sk" class="state-tag" :class="stateTagClass(sk, sv)">{{ sk }}={{ sv }}</span>
                  </td>
                </tr>
                <!-- 展開按鈕 -->
                <tr class="ctrl-expand-row">
                  <td colspan="5">
                    <a-spin v-if="ctrlLogExpandLoading" size="small" />
                    <a-button v-else size="small" type="dashed" style="font-size:12px;color:#8c8c8c;width:100%;" @click="expandCtrlLog">
                      ··· 點擊展開完整開獎過程 ···
                    </a-button>
                  </td>
                </tr>
                <tr v-for="(r, idx) in ctrlLogData.end_logs" :key="'e'+idx"
                  :id="'ctrl-row-' + ((ctrlLogData.start_logs ? ctrlLogData.start_logs.length : 0) + idx)"
                  :class="ctrlLogRowClass(r)">
                  <td class="ctrl-cell-time">{{ r.datetime }}</td>
                  <td class="ctrl-cell-dir">
                    <a-tag :color="r.log_direction === 'send' ? 'blue' : 'green'" style="margin:0;font-size:11px;">
                      {{ r.log_direction === 'send' ? '送出' : '回傳' }}
                    </a-tag>
                  </td>
                  <td class="ctrl-cell-action">
                    <a-tag color="orange" style="margin:0;font-size:11px;white-space:normal;word-break:break-all;">{{ r.action_label || r.action }}</a-tag>
                  </td>
                  <td class="ctrl-cell-desc" v-html="fmtActionDesc(r.action_desc)"></td>
                  <td class="ctrl-cell-state">
                    <span v-for="(sv, sk) in parseMachineState(r.machine_state)" :key="sk" class="state-tag" :class="stateTagClass(sk, sv)">{{ sk }}={{ sv }}</span>
                  </td>
                </tr>
                <tr v-if="(!ctrlLogData.start_logs || ctrlLogData.start_logs.length === 0) && (!ctrlLogData.end_logs || ctrlLogData.end_logs.length === 0)">
                  <td colspan="5" style="text-align:center;color:#8c8c8c;padding:16px;">暫無控制日志</td>
                </tr>
              </template>
              <!-- 完整模式 -->
              <template v-else>
                <tr v-for="(r, idx) in ctrlLogData.ctrl_logs" :key="idx"
                  :id="'ctrl-row-' + idx" :class="ctrlLogRowClass(r)">
                  <td class="ctrl-cell-time">{{ r.datetime }}</td>
                  <td class="ctrl-cell-dir">
                    <a-tag :color="r.log_direction === 'send' ? 'blue' : 'green'" style="margin:0;font-size:11px;">
                      {{ r.log_direction === 'send' ? '送出' : '回傳' }}
                    </a-tag>
                  </td>
                  <td class="ctrl-cell-action">
                    <a-tag color="orange" style="margin:0;font-size:11px;white-space:normal;word-break:break-all;">{{ r.action_label || r.action }}</a-tag>
                  </td>
                  <td class="ctrl-cell-desc" v-html="fmtActionDesc(r.action_desc)"></td>
                  <td class="ctrl-cell-state">
                    <span v-for="(sv, sk) in parseMachineState(r.machine_state)" :key="sk" class="state-tag" :class="stateTagClass(sk, sv)">{{ sk }}={{ sv }}</span>
                  </td>
                </tr>
                <tr v-if="!ctrlLogData.ctrl_logs || ctrlLogData.ctrl_logs.length === 0">
                  <td colspan="5" style="text-align:center;color:#8c8c8c;padding:16px;">暫無控制日志</td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
        <div v-if="ctrlLogData.time_range" style="margin-top:8px;font-size:11px;color:#8c8c8c;display:flex;align-items:center;flex-wrap:wrap;gap:8px;">
          <span>開獎時段：<b>{{ ctrlLogData.time_range.start }}</b> ~ <b>{{ ctrlLogData.time_range.end }}</b></span>
          <a-tag v-if="ctrlLogData.mode === 'preview'" color="default" style="font-size:10px;margin:0;">預覽模式：開始 + 結束各10筆</a-tag>
          <a-tag v-else color="blue" style="font-size:10px;margin:0;">完整日志</a-tag>
          <span v-if="ctrlLogTargetWin" style="color:#389e0d;font-weight:600;">🎯 目標得分 {{ ctrlLogTargetWin }}（綠色高亮）</span>
        </div>
      </div>
    </a-spin>
  </a-modal>
</template>

<script>
export default {
  name: 'PlayerFinanceSummary',
  props: {
    player_id:    { type: Number, default: 0 },
    player_uuid:  { type: String, default: '' },
    player_phone: { type: String, default: '' },
    player_name:  { type: String, default: '' },
    search_url:   { type: String, default: '' },
    date_types:   { type: Array,  default: () => [] },
  },
  data() {
    return {
      dateType:    null,
      dateRange:   [],
      loading:     false,
      searched:    false,
      reportData:  null,
      reportMeta:  null,
      activeDescId: null,
      lotteryDetailVisible:  false,
      lotteryDetailLoading:  false,
      lotteryDetailData:     null,
      lotteryDetailCateName: '',
      expandedMachines:      {},
      _timelineCache:        {},
      ctrlLogVisible:       false,
      ctrlLogLoading:       false,
      ctrlLogExpandLoading: false,
      ctrlLogData:          null,
      ctrlLogTitle:         '',
      ctrlLogTargetWin:     0,
      ctrlLogMachineId:     0,
      ctrlLogStartTime:     '',
      ctrlLogEndTime:       '',
    };
  },
  computed: {
    dateTypeOptions() {
      return this.date_types.map(d => ({ value: d.value, label: d.label }));
    },
    lotteryDetailUrl() {
      return this.search_url.replace('playerFinanceSearch', 'playerSteelBallLotteryDetail');
    },
    ctrlLogUrl() {
      return this.search_url.replace('playerFinanceSearch', 'playerSteelBallCtrlLog');
    },
    slotTotal() {
      if (!this.reportData?.slot?.length) return null;
      const rows = this.reportData.slot;
      const sum  = k => rows.reduce((a, r) => a + (Number(r[k]) || 0), 0);
      const up   = sum('up_point'), down = sum('down_point');
      const pres = sum('pressure'), scr  = sum('score');
      return {
        up_point:           up,
        down_point:         down,
        subtotal:           up - down,
        lottery:            sum('lottery'),
        total_profit:       sum('total_profit'),
        rtp:                up > 0 ? Math.round(down / up * 10000) / 100 : 0,
        pressure:           pres,
        score:              scr,
        press_score_profit: scr - pres,
        press_score_rtp:    pres > 0 ? Math.round(scr / pres * 10000) / 100 : 0,
        reverse_water_pool: sum('reverse_water_pool'),
        children_cashback:  sum('children_cashback'),
      };
    },
    steelBallTotal() {
      if (!this.reportData?.steel_ball?.length) return null;
      const rows = this.reportData.steel_ball;
      const sum  = k => rows.reduce((a, r) => a + (Number(r[k]) || 0), 0);
      const up   = sum('up_point'), down = sum('down_point');
      return {
        up_point:           up,
        down_point:         down,
        subtotal:           up - down,
        lottery:            sum('lottery'),
        total_profit:       sum('total_profit'),
        rtp:                up > 0 ? Math.round(down / up * 10000) / 100 : 0,
        ball_count:         sum('ball_count'),
        reverse_water_pool: sum('reverse_water_pool'),
        children_cashback:  sum('children_cashback'),
      };
    },
    electronicDataRange() {
      const pad = n => String(n).padStart(2, '0');
      const now  = new Date();
      const from = new Date(now.getFullYear(), now.getMonth() - 2, 1);
      return `${from.getFullYear()}-${pad(from.getMonth() + 1)} ~ ${now.getFullYear()}-${pad(now.getMonth() + 1)}`;
    },
  },
  methods: {
    truncateDecimals(num, decimals) {
      const factor = Math.pow(10, decimals);
      return Math.trunc(num * factor) / factor;
    },
    fmtNum(val) {
      const n = Number(val) || 0;
      return this.truncateDecimals(n, 2).toLocaleString('zh-TW', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    },
    fmtIncome(val) {
      const n = Number(val) || 0;
      if (n === 0) return '0.00';
      return '+' + this.truncateDecimals(n, 2).toLocaleString('zh-TW', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    },
    fmtExpense(val) {
      const n = Number(val) || 0;
      if (n === 0) return '0.00';
      return '-' + this.truncateDecimals(Math.abs(n), 2).toLocaleString('zh-TW', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    },
    fmtNumSign(val) {
      const n = Number(val) || 0;
      if (n === 0) return '0.00';
      const formatted = this.truncateDecimals(Math.abs(n), 2).toLocaleString('zh-TW', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      return (n > 0 ? '+' : '-') + formatted;
    },
    fmtPct(val) {
      return (Number(val) || 0).toFixed(2) + '%';
    },
    profitClass(val) {
      const n = Number(val);
      if (n > 0) return 'profit-positive';
      if (n < 0) return 'profit-negative';
      return '';
    },
    rtpClass(val) {
      const n = Number(val) || 0;
      if (n === 0) return '';
      return n < 100 ? 'profit-positive' : 'profit-negative';
    },
    onDateTypeChange(val) {
      if (val) this.dateRange = [];
    },
    scrollToDesc(id) {
      this.activeDescId = id;
      this.$nextTick(() => {
        const el = document.getElementById(id);
        if (el) el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      });
    },
    calcShiftRange(dateType, dateRange) {
      const pad  = n => String(n).padStart(2, '0');
      const fmt  = d => `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}`;
      const s8   = d => `${fmt(d)} 08:00`;
      const add  = (d, n) => { const r = new Date(d); r.setDate(r.getDate() + n); return r; };
      const addM = (d, n) => new Date(d.getFullYear(), d.getMonth() + n, 1);
      const mon  = d => { const dow = d.getDay() === 0 ? 6 : d.getDay()-1; return add(d, -dow); };

      if (dateType) {
        const label = (this.date_types || []).find(t => t.value === Number(dateType));
        const lbl   = label ? label.label : '';
        const now   = new Date();
        const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
        const bd    = now.getHours() >= 8 ? today : add(today, -1);
        let start, end;
        switch (Number(dateType)) {
          case 1: start = bd;            end = add(bd, 1);             break;
          case 2: start = add(bd, -1);   end = bd;                     break;
          case 3: start = mon(today);    end = add(mon(today), 7);     break;
          case 4: { const tm = mon(today); start = add(tm, -7); end = tm; break; }
          case 5: start = new Date(today.getFullYear(), today.getMonth(), 1); end = addM(today, 1); break;
          case 6: start = addM(today, -1); end = new Date(today.getFullYear(), today.getMonth(), 1); break;
          default: return lbl;
        }
        return `${lbl}　${s8(start)} ~ ${s8(end)}`;
      }
      if (dateRange && dateRange[0]) {
        return dateRange[1] ? `${dateRange[0]} ~ ${dateRange[1]}` : dateRange[0];
      }
      return '全部時間';
    },
    fmtOpContent(content) {
      if (!content) return '-';
      try {
        const obj = JSON.parse(content);
        if (typeof obj === 'object' && obj !== null) {
          return Object.entries(obj).map(([k, v]) => `${k}: ${typeof v === 'object' ? JSON.stringify(v) : v}`).join('  |  ');
        }
      } catch (_) {}
      return content;
    },
    toggleMachine(machineId) {
      if (this.expandedMachines[machineId]) {
        delete this.expandedMachines[machineId];
      } else {
        this.expandedMachines[machineId] = true;
      }
    },
    mergedTimeline(r) {
      if (!this._timelineCache) this._timelineCache = {};
      if (this._timelineCache[r.machine_id]) return this._timelineCache[r.machine_id];
      const rows = [];
      (r.up_records || []).forEach(u => rows.push({ ...u, uid: 'u' + u.id }));
      (r.down_records || []).forEach(d => rows.push({ ...d, uid: 'd' + d.id }));
      (r.lottery_records || []).forEach(l => rows.push({ ...l, uid: 'l' + l.id }));
      rows.sort((a, b) => {
        const ta = a.sort_time || a.created_at || a.start_at || '';
        const tb = b.sort_time || b.created_at || b.start_at || '';
        return ta < tb ? -1 : ta > tb ? 1 : 0;
      });
      this._timelineCache[r.machine_id] = rows;
      return rows;
    },
    fmtActionDesc(desc) {
      if (!desc) return '-';
      // 先 escape HTML，再對 key=value 做高亮
      const esc = s => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
      return esc(desc).replace(/(得分|分|轉數|轉数)=(-?\d+(?:\.\d+)?)/g, (match, key, val) => {
        const num = parseFloat(val);
        let cls = 'desc-hl';
        if (key === '得分' && this.ctrlLogTargetWin > 0 && num === this.ctrlLogTargetWin) {
          cls = 'desc-hl-match';
        } else if ((key === '分' || key === '得分') && num === 0) {
          cls = 'desc-hl-zero';
        } else if ((key === '轉數' || key === '轉数') && num === 90) {
          cls = 'desc-hl-turn90';
        }
        return `<span class="${cls}">${match}</span>`;
      });
    },
    parseMachineState(stateStr) {
      if (!stateStr) return {};
      try {
        const obj = typeof stateStr === 'string' ? JSON.parse(stateStr) : stateStr;
        if (typeof obj !== 'object' || obj === null) return {};
        // 只顯示數值型狀態欄位
        const result = {};
        const keyMap = { point: '分', score: '得分', turn: '轉數', gaming: '遊戲', keeping: '保留' };
        for (const [k, v] of Object.entries(obj)) {
          if (typeof v === 'number' || typeof v === 'boolean') {
            result[keyMap[k] || k] = v;
          }
        }
        return result;
      } catch (_) { return {}; }
    },
    stateTagClass(key, val) {
      if (key === '得分' && this.ctrlLogTargetWin > 0 && Number(val) === this.ctrlLogTargetWin) {
        return 'state-tag-match';
      }
      if (key === '分' && Number(val) === 0) return 'state-tag-zero';
      if (key === '得分' && Number(val) === 0) return 'state-tag-zero';
      if (key === '轉數' && Number(val) === 90) return 'state-tag-turn90';
      return '';
    },
    ctrlLogRowClass(row) {
      const state = this.parseMachineState(row.machine_state);
      const score = state['得分'] !== undefined ? Number(state['得分']) : -1;
      const point = state['分'] !== undefined ? Number(state['分']) : -1;
      const turn  = state['轉數'] !== undefined ? Number(state['轉數']) : -1;
      if (this.ctrlLogTargetWin > 0 && score === this.ctrlLogTargetWin) {
        return 'ctrl-row-match';
      }
      if (point === 0 && score === 0 && turn === 90) {
        return 'ctrl-row-special';
      }
      return '';
    },
    showCtrlLog(machineId, machineCode, startTime, endTime, targetWin = 0) {
      this.ctrlLogTitle         = `機台 ${machineCode || machineId} — 大賞控制日志`;
      this.ctrlLogTargetWin     = Number(targetWin) || 0;
      this.ctrlLogMachineId     = machineId;
      this.ctrlLogStartTime     = startTime;
      this.ctrlLogEndTime       = endTime || startTime;
      this.ctrlLogVisible       = true;
      this.ctrlLogLoading       = true;
      this.ctrlLogExpandLoading = false;
      this.ctrlLogData          = null;
      this.$request({
        url:    this.ctrlLogUrl,
        method: 'post',
        data:   { machine_id: machineId, start_time: startTime, end_time: endTime || startTime, mode: 'preview' },
      }).then(res => {
        this.ctrlLogLoading = false;
        if (res.code === 200) {
          this.ctrlLogData = res.data;
          this.scrollToCtrlLogMatch();
        } else {
          this.$message.error(res.msg || '查詢失敗');
        }
      }).catch(() => {
        this.ctrlLogLoading = false;
        this.$message.error('查詢失敗，請稍後重試');
      });
    },
    expandCtrlLog() {
      this.ctrlLogExpandLoading = true;
      this.$request({
        url:    this.ctrlLogUrl,
        method: 'post',
        data:   { machine_id: this.ctrlLogMachineId, start_time: this.ctrlLogStartTime, end_time: this.ctrlLogEndTime, mode: 'full' },
      }).then(res => {
        this.ctrlLogExpandLoading = false;
        if (res.code === 200) {
          this.ctrlLogData = res.data;
          this.scrollToCtrlLogMatch();
        } else {
          this.$message.error(res.msg || '查詢失敗');
        }
      }).catch(() => {
        this.ctrlLogExpandLoading = false;
        this.$message.error('查詢失敗，請稍後重試');
      });
    },
    scrollToCtrlLogMatch() {
      if (!this.ctrlLogTargetWin || !this.ctrlLogData) return;
      this.$nextTick(() => {
        const data = this.ctrlLogData;
        const logs = data.mode === 'full'
          ? (data.ctrl_logs || [])
          : [...(data.start_logs || []), ...(data.end_logs || [])];
        const idx = logs.findIndex(r => {
          const st = this.parseMachineState(r.machine_state);
          return Number(st['得分']) === this.ctrlLogTargetWin;
        });
        if (idx >= 0) {
          const el = document.getElementById('ctrl-row-' + idx);
          if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
      });
    },
    showLotteryDetail(cateId, cateName) {
      this.lotteryDetailCateName = cateName;
      this.lotteryDetailVisible  = true;
      this.lotteryDetailLoading  = true;
      this.lotteryDetailData     = null;
      this.expandedMachines      = {};
      this._timelineCache        = {};

      const payload = {
        player_id:  this.player_id,
        cate_id:    cateId,
        date_type:  this.dateType || '',
        start_date: this.dateType ? '' : (this.dateRange && this.dateRange[0] ? this.dateRange[0] : ''),
        end_date:   this.dateType ? '' : (this.dateRange && this.dateRange[1] ? this.dateRange[1] : ''),
      };

      this.$request({
        url:    this.lotteryDetailUrl,
        method: 'post',
        data:   payload,
      }).then(res => {
        this.lotteryDetailLoading = false;
        if (res.code === 200) {
          this.lotteryDetailData = res.data;
        } else {
          this.$message.error(res.msg || '查詢失敗');
        }
      }).catch(() => {
        this.lotteryDetailLoading = false;
        this.$message.error('查詢失敗，請稍後重試');
      });
    },
    handleSearch() {
      if (!this.dateType && (!this.dateRange || !this.dateRange[0])) {
        this.$message.warning('請選擇時間類型或查詢時間範圍');
        return;
      }

      this.loading    = true;
      this.reportData = null;
      this.reportMeta = {
        timeRange: this.calcShiftRange(this.dateType, this.dateRange),
      };

      const payload = {
        player_id:  this.player_id,
        date_type:  this.dateType || '',
        start_date: this.dateType ? '' : (this.dateRange && this.dateRange[0] ? this.dateRange[0] : ''),
        end_date:   this.dateType ? '' : (this.dateRange && this.dateRange[1] ? this.dateRange[1] : ''),
      };

      this.$request({
        url:    this.search_url,
        method: 'post',
        data:   payload,
      }).then(res => {
        this.loading  = false;
        this.searched = true;
        if (res.code === 200) {
          this.reportData = res.data;
        } else {
          this.$message.error(res.msg || '查詢失敗');
        }
      }).catch(() => {
        this.loading  = false;
        this.searched = true;
        this.$message.error('查詢失敗，請稍後重試');
      });
    },
  },
};
</script>

<style scoped>
.pfs-wrap          { padding: 16px; height: calc(100vh - 120px); overflow: hidden; display: flex; flex-direction: column; }
.pfs-main          { display: flex; gap: 12px; flex: 1; min-height: 0; }
.pfs-result-wrap   { flex: 1; min-width: 0; overflow-y: auto; overflow-x: hidden; }

/* 玩家信息欄 */
.player-info-bar   { display: flex; align-items: center; gap: 6px; padding: 8px 12px; margin-bottom: 12px; background: #f0f5ff; border: 1px solid #adc6ff; border-radius: 8px; flex-wrap: wrap; }
.player-info-label { font-size: 11px; color: #8c8c8c; }
.player-info-uuid  { font-size: 14px; font-weight: 700; color: #1d39c4; }
.player-info-sep   { color: #adb5bd; }
.player-info-phone { font-size: 13px; color: #595959; }
.player-info-name  { font-size: 13px; color: #595959; }

/* 說明面板 */
.pfs-desc-panel    { width: 240px; flex-shrink: 0; display: flex; flex-direction: column; background: #fff; border: 1px solid #f0f0f0; border-radius: 8px; overflow: hidden; }
.pfs-desc-content  { flex: 1; overflow-y: auto; padding: 12px; }
.desc-panel-title  { font-size: 13px; font-weight: 700; color: #1677ff; padding: 10px 12px; border-bottom: 1px solid #f0f0f0; background: #f0f5ff; flex-shrink: 0; }

.tab2-desc-block        { margin-bottom: 4px; }
.tab2-desc-block-title  { font-size: 12px; font-weight: 700; color: #1677ff; margin-bottom: 6px; }
.tab2-desc-text         { font-size: 11px; color: #595959; line-height: 1.65; }

.desc-item        { padding: 5px 6px 5px 8px; margin-bottom: 3px; border-radius: 4px; border-left: 2px solid transparent; transition: background .2s, border-color .2s; scroll-margin-top: 4px; }
.desc-item-name   { font-size: 11px; font-weight: 700; color: #262626; margin-bottom: 2px; }
.desc-item-body   { font-size: 10px; color: #595959; line-height: 1.6; }
.desc-item-active { background: #e6f4ff; border-left-color: #1677ff; }
.desc-source      { display: inline-block; margin-top: 3px; font-size: 10px; color: #8c8c8c; font-style: italic; }

/* 合計列 */
.total-row       { background: #f0f5ff; font-weight: 700; }
.total-label     { color: #1677ff !important; }

/* 大賞可展開行 */
.machine-summary-row { cursor: pointer; }
.machine-summary-row:hover { background: #e6f4ff !important; }
.lottery-total-row { background: #f5f5f5; border-top: 2px solid #d9d9d9; }
.detail-expand-row { background: #fafafa; }
.detail-sub-table { margin: 0; border: none; }
.detail-sub-table th { background: #f0f5ff !important; font-size: 12px; padding: 6px 10px; }
.detail-sub-table td { font-size: 12px; padding: 6px 10px; }
.detail-win-anchor:hover { text-decoration: underline; }

/* 合併時間軸 */
.timeline-table { table-layout: fixed; width: 100%; }
.timeline-row-up     { background: #f6ffed; }
.timeline-row-down   { background: #fff1f0; }
.timeline-row-lottery{ background: #fff7e6; }
.timeline-tag { display: inline-block; padding: 1px 7px; border-radius: 10px; font-size: 11px; font-weight: 600; }
.timeline-tag-up      { background: #d9f7be; color: #237804; }
.timeline-tag-down    { background: #ffa39e; color: #820014; }
.timeline-tag-leave   { background: #d9d9d9; color: #434343; }
.timeline-tag-lottery { background: #ffd591; color: #874d00; }
.timeline-row-leave   { background: #fafafa; }

/* 控制日志專用表格 */
.ctrl-log-table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 12px; }
.ctrl-log-table th,
.ctrl-log-table td { border: 1px solid #d9d9d9; padding: 6px 8px; vertical-align: middle; white-space: normal; word-break: break-word; text-align: left; }
.ctrl-log-table thead tr { background: #fafafa; font-weight: 600; color: #595959; }
.ctrl-log-table tbody tr:hover { background: #f5f5f5; }

/* 各欄 */
.ctrl-cell-time   { white-space: nowrap; color: #595959; font-size: 11px; }
.ctrl-cell-dir    { text-align: center; }
.ctrl-cell-action { text-align: center; }
.ctrl-cell-desc   { color: #595959; font-size: 11px; word-break: break-all; }
.ctrl-cell-state  { }

/* 控制日志行高亮 */
.ctrl-row-match   { background: #f6ffed !important; border-left: 3px solid #52c41a !important; }
.ctrl-row-special { background: #fff7e6 !important; border-left: 3px solid #fa8c16 !important; }

/* 展開行 */
.ctrl-expand-row td { background: #f0f0f0; padding: 5px 8px !important; border-color: #e0e0e0 !important; }

/* 機台狀態 tag */
.state-tag        { display: inline-block; margin: 1px 2px; padding: 1px 5px; border-radius: 3px; font-size: 10px; background: #f5f5f5; color: #595959; }
.state-tag-match  { background: #b7eb8f; color: #135200; font-weight: 700; }
.state-tag-zero   { background: #fff1f0; color: #cf1322; }
.state-tag-turn90 { background: #e6f4ff; color: #0958d9; font-weight: 700; }

/* 說明欄位 key=value 高亮 */
.desc-hl        { font-weight: 600; color: #1677ff; }
.desc-hl-match  { font-weight: 700; background: #b7eb8f; color: #135200; padding: 0 2px; border-radius: 2px; }
.desc-hl-zero   { font-weight: 600; color: #cf1322; }
.desc-hl-turn90 { font-weight: 600; color: #0958d9; }

/* 可點擊鏈接 */
.val-link { color: #1677ff; cursor: pointer; text-decoration: underline; font-weight: 600; }
.val-link:hover { color: #4096ff; }

/* 大賞明細 Modal 標題 */
.lottery-detail-section-title { font-size: 13px; font-weight: 700; color: #1677ff; margin-bottom: 8px; padding-left: 8px; border-left: 3px solid #1677ff; }

/* 並排卡片 */
.side-by-side-cards { display: flex; gap: 12px; margin-bottom: 16px; align-items: flex-start; }
.side-card          { flex: 1; min-width: 0; }

/* 報表頭部 */
.report-header-bar          { display: flex; align-items: center; gap: 8px; padding: 10px 16px; margin-bottom: 12px; background: #f0f5ff; border: 1px solid #adc6ff; border-radius: 8px; flex-wrap: wrap; }
.report-header-store        { font-size: 15px; font-weight: 700; color: #1d39c4; }
.report-header-sep          { color: #adb5bd; }
.report-header-time         { font-size: 13px; color: #262626; }
.report-header-shift-badge  { margin-left: 4px; padding: 1px 8px; background: #fff7e6; border: 1px solid #ffd591; border-radius: 10px; font-size: 11px; color: #d46b08; font-weight: 600; }

/* finance-summary 佈局 */
.finance-summary { padding: 0; }
.section-card    { margin-bottom: 16px; }

/* 通用 report table */
.report-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.report-table th,
.report-table td { border: 1px solid #d9d9d9; padding: 8px 12px; text-align: center; white-space: nowrap; }
.report-table thead tr { background-color: #fafafa; font-weight: 600; color: #595959; }
.report-table tbody tr:hover { background-color: #f5f5f5; }
.subtotal-col { font-weight: 600; background-color: #f6ffed; }

/* vertical table (斯洛/鋼珠) */
.vertical-table { width: 100%; }
.vertical-table .item-label { text-align: left; color: #595959; padding-left: 16px; }

/* clickable headers */
.th-link { cursor: pointer; user-select: none; }
.th-link:hover { color: #1677ff; background: #e6f4ff !important; }
.section-title-link { cursor: pointer; }
.section-title-link:hover { color: #0958d9; }

/* profit colors */
.profit-positive { color: #389e0d; font-weight: 600; }
.profit-negative { color: #cf1322; font-weight: 600; }

/* income / expense */
.val-income  { color: #389e0d; font-weight: 600; }
.val-expense { color: #cf1322; font-weight: 600; }
.note-small  { display: block; font-size: 10px; font-weight: 400; color: #8c8c8c; line-height: 1.3; }

/* 玩家輸贏 */
.th-player-diff { background: #fff7e6 !important; border-left: 2px solid #ffa940 !important; border-right: 2px solid #ffa940 !important; }
.td-player-diff { background: #fff7e6; border-left: 2px solid #ffa940 !important; border-right: 2px solid #ffa940 !important; font-style: italic; }

/* RTP */
.th-rtp { background: #e6fffb !important; border-left: 2px solid #36cfc9 !important; border-right: 2px solid #36cfc9 !important; color: #006d75 !important; }
.td-rtp { background: #e6fffb; border-left: 2px solid #36cfc9 !important; border-right: 2px solid #36cfc9 !important; font-weight: 600; }
</style>
