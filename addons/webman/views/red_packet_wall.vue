<template>
  <div class="red-packet-wall-page">
    <!-- 工具列 -->
    <div class="toolbar">
      <a-space>
        <a-select v-model:value="filterStatus" style="width:110px" @change="loadActivities">
          <a-select-option value="all">全部</a-select-option>
          <a-select-option value="draft">{{ trans.statusDraft }}</a-select-option>
          <a-select-option value="active">{{ trans.statusActive }}</a-select-option>
          <a-select-option value="ended">{{ trans.statusEnded }}</a-select-option>
        </a-select>
        <a-button :loading="activityLoading" @click="loadActivities">
          <reload-outlined /> {{ trans.refresh }}
        </a-button>
        <a-button type="primary" @click="showActivityModal()">
          <plus-outlined /> {{ trans.createActivity }}
        </a-button>
      </a-space>
      <!-- 活動統計 -->
      <a-space class="stats-bar" v-if="activities.length">
        <a-statistic-countdown v-if="false" />
        <span class="stat-chip total">共 {{ activities.length }} 個</span>
        <span class="stat-chip active" v-if="activeCount">進行中 {{ activeCount }}</span>
        <span class="stat-chip draft" v-if="draftCount">草稿 {{ draftCount }}</span>
        <span class="stat-chip ended" v-if="endedCount">已結束 {{ endedCount }}</span>
      </a-space>
    </div>

    <!-- 活動列表 -->
    <a-table
      :dataSource="activities"
      :columns="activityColumns"
      :loading="activityLoading"
      :pagination="false"
      rowKey="id"
      :expandedRowKeys="expandedKeys"
      @expand="onExpand"
      size="small"
      bordered
      style="margin-top:12px"
      :scroll="{ x: 1500 }"
    >
      <template #bodyCell="{ column, record }">
        <!-- 狀態 -->
        <template v-if="column.key === 'status'">
          <a-badge :status="statusBadge(record.status)" :text="statusText(record.status)" />
        </template>
        <!-- 是否已生成 -->
        <template v-if="column.key === 'generated'">
          <check-circle-two-tone v-if="record.generated_at" two-tone-color="#52c41a" style="font-size:16px" />
          <clock-circle-outlined v-else style="font-size:16px;color:#bfbfbf" />
        </template>
        <!-- 領取進度 -->
        <template v-if="column.key === 'progress'">
          <div class="progress-cell">
            <div class="progress-text">
              <span class="claimed">{{ record.real_claimed_count || 0 }}</span>
              <span class="separator"> / </span>
              <span class="total">{{ record.total_slots }}</span>
            </div>
            <a-progress
              :percent="record.total_slots ? Math.round((record.real_claimed_count || 0) / record.total_slots * 100) : 0"
              :show-info="false"
              size="small"
              status="active"
              :stroke-color="{ from: '#ff7a45', to: '#ff4d4f' }"
              style="margin-top:2px"
            />
          </div>
        </template>
        <!-- 操作 -->
        <template v-if="column.key === 'actions'">
          <div class="action-block">
            <!-- 配置操作 -->
            <a-space size="small">
              <a-button size="small" @click="showActivityModal(record)">
                <edit-outlined /> {{ trans.edit }}
              </a-button>
              <a-tooltip :title="record.generated_at ? '已生成，不可再新增獎品' : ''">
                <a-button
                  size="small"
                  type="primary"
                  ghost
                  :disabled="!!record.generated_at"
                  @click="showPrizeModal(record)"
                ><gift-outlined /> {{ trans.addPrize }}</a-button>
              </a-tooltip>
              <a-tooltip :title="generateTooltip(record)">
                <a-popconfirm
                  :title="trans.confirmGenerate"
                  :disabled="!!record.generated_at || record.prize_total_qty !== record.total_slots"
                  @confirm="doGenerate(record)"
                >
                  <a-button
                    size="small"
                    type="primary"
                    :disabled="!!record.generated_at || record.prize_total_qty !== record.total_slots"
                  ><thunderbolt-outlined /> {{ trans.generate }}</a-button>
                </a-popconfirm>
              </a-tooltip>
            </a-space>
            <!-- 運營操作 -->
            <a-space size="small" style="margin-top:5px">
              <a-button size="small" @click="showScopeModal(record)">
                <control-outlined /> 打碼範圍
              </a-button>
              <a-tooltip :title="record.status !== 'active' ? '活動進行中才可補發機會' : ''">
                <a-button
                  size="small"
                  :disabled="record.status !== 'active'"
                  @click="showIssueChanceModal(record)"
                ><send-outlined /> {{ trans.issueChance }}</a-button>
              </a-tooltip>
              <a-popconfirm
                :title="trans.confirmEnd"
                :disabled="record.status === 'ended' || record.status === 'draft'"
                @confirm="doEndActivity(record)"
              >
                <a-tooltip :title="record.status === 'draft' ? '草稿狀態無法結束' : record.status === 'ended' ? '活動已結束' : ''">
                  <a-button size="small" danger :disabled="record.status === 'ended' || record.status === 'draft'">
                    <stop-outlined /> {{ trans.end }}
                  </a-button>
                </a-tooltip>
              </a-popconfirm>
              <a-popconfirm
                :title="trans.confirmDelete"
                :disabled="record.status === 'active'"
                @confirm="doDeleteActivity(record)"
              >
                <a-tooltip :title="record.status === 'active' ? '進行中活動不可刪除' : ''">
                  <a-button size="small" danger :disabled="record.status === 'active'">
                    <delete-outlined /> {{ trans.delete }}
                  </a-button>
                </a-tooltip>
              </a-popconfirm>
            </a-space>
          </div>
        </template>
      </template>

      <!-- 展開：獎品配置 -->
      <template #expandedRowRender="{ record }">
        <div class="prize-config-panel">
          <div class="panel-header">
            <span class="panel-title">
              <gift-outlined style="margin-right:6px;color:#fa8c16" />
              獎品配置
              <a-divider type="vertical" />
              <span :class="getPrizeTotalQty(record.id) === record.total_slots ? 'qty-ok' : 'qty-warn'">
                {{ getPrizeTotalQty(record.id) }} / {{ record.total_slots }} 個
              </span>
              <a-tag v-if="getPrizeTotalQty(record.id) === record.total_slots" color="success" style="margin-left:6px">
                <check-outlined /> 數量符合
              </a-tag>
              <a-tag v-else color="warning" style="margin-left:6px">
                尚差 {{ record.total_slots - getPrizeTotalQty(record.id) }} 個
              </a-tag>
            </span>
            <a-button
              v-if="!record.generated_at"
              type="primary"
              size="small"
              ghost
              @click="showPrizeModal(record)"
            ><plus-outlined /> {{ trans.addPrize }}</a-button>
          </div>
          <a-table
            :dataSource="prizeConfigs[record.id] || []"
            :columns="prizeColumns"
            :loading="!!prizeLoading[record.id]"
            rowKey="id"
            size="small"
            :pagination="false"
            style="margin-top:8px"
          >
            <template #bodyCell="{ column, record: cfg }">
              <template v-if="column.key === 'prize_type'">
                <a-tag :color="prizeTypeColor(cfg.prize_type)">{{ prizeTypeText(cfg.prize_type) }}</a-tag>
              </template>
              <template v-if="column.key === 'prize_actions'">
                <a-space v-if="!getActivity(cfg.activity_id)?.generated_at">
                  <a-button size="small" @click="showPrizeModal(getActivity(cfg.activity_id), cfg)">
                    <edit-outlined /> {{ trans.edit }}
                  </a-button>
                  <a-popconfirm title="確定刪除此獎品配置？" @confirm="doDeletePrizeConfig(cfg, getActivity(cfg.activity_id))">
                    <a-button size="small" danger>
                      <delete-outlined /> {{ trans.delete }}
                    </a-button>
                  </a-popconfirm>
                </a-space>
                <a-tag v-else color="default"><lock-outlined /> 已鎖定</a-tag>
              </template>
            </template>
          </a-table>
        </div>
      </template>
    </a-table>

    <!-- ── 活動 Drawer ──────────────────────────────────────────────────────── -->
    <a-drawer
      v-model:visible="activityModalVisible"
      :title="editingActivity ? trans.edit : trans.createActivity"
      width="600"
      :body-style="{ paddingBottom: '80px' }"
      placement="right"
      destroyOnClose
      @close="activityModalVisible = false"
    >
      <a-form :model="activityForm" layout="vertical">
        <!-- 活動名稱 -->
        <a-form-item :label="trans.fieldName" required>
          <a-input
            v-model:value="activityForm.name"
            :placeholder="trans.phName"
            size="large"
          />
        </a-form-item>

        <!-- 打碼門檻 & 格子總數（並排） -->
        <a-row :gutter="16">
          <a-col :span="12">
            <a-form-item :label="trans.fieldWagerPerChance">
              <a-input-number
                v-model:value="activityForm.wager_per_chance"
                :min="0"
                :precision="2"
                style="width:100%"
                :disabled="!!editingActivity && !!editingActivity.generated_at"
              >
                <template #addonAfter>元/次</template>
              </a-input-number>
              <div class="field-hint">0 表示不透過打碼觸發</div>
            </a-form-item>
          </a-col>
          <a-col :span="12">
            <a-form-item :label="trans.fieldTotalSlots" required>
              <a-input-number
                v-model:value="activityForm.total_slots"
                :min="1"
                :placeholder="trans.phTotalSlots"
                style="width:100%"
                :disabled="!!editingActivity && !!editingActivity.generated_at"
              >
                <template #addonAfter>格</template>
              </a-input-number>
            </a-form-item>
          </a-col>
        </a-row>

        <!-- 開始 & 結束時間（並排） -->
        <a-row :gutter="16">
          <a-col :span="12">
            <a-form-item :label="trans.fieldStartAt">
              <a-date-picker
                v-model:value="activityForm.start_at"
                show-time
                format="YYYY-MM-DD HH:mm:ss"
                value-format="YYYY-MM-DD HH:mm:ss"
                style="width:100%"
                placeholder="不填則立即生效"
              />
            </a-form-item>
          </a-col>
          <a-col :span="12">
            <a-form-item :label="trans.fieldEndAt">
              <a-date-picker
                v-model:value="activityForm.end_at"
                show-time
                format="YYYY-MM-DD HH:mm:ss"
                value-format="YYYY-MM-DD HH:mm:ss"
                style="width:100%"
                placeholder="不填則長期有效"
              />
            </a-form-item>
          </a-col>
        </a-row>

        <!-- 玩法說明 -->
        <a-form-item label="玩法說明">
          <div class="desc-toolbar">
            <span class="desc-hint">展示於玩家端，說明活動規則與獎品種類</span>
            <a-button size="small" type="dashed" @click="fillDefaultDescription">
              <file-text-outlined /> 填入預設說明
            </a-button>
          </div>
          <a-textarea
            v-model:value="activityForm.description"
            :rows="12"
            placeholder="請輸入活動玩法說明（選填）"
            :maxlength="2000"
            show-count
            style="margin-top:6px;font-size:13px;line-height:1.7"
          />
        </a-form-item>
      </a-form>

      <!-- Drawer 底部操作列（與摸獎券相同的固定定位寫法） -->
      <div class="drawer-footer">
        <a-button @click="activityModalVisible = false" style="margin-right:8px">
          {{ trans.cancel }}
        </a-button>
        <a-button type="primary" :loading="activitySaving" @click="submitActivity">
          {{ trans.save }}
        </a-button>
      </div>
    </a-drawer>

    <!-- ── 獎品配置 Modal ────────────────────────────────────────────────────── -->
    <a-modal
      v-model:visible="prizeModalVisible"
      :title="editingPrize ? trans.edit + ' — ' + prizeTypeText(editingPrize.prize_type) : trans.addPrize"
      :confirmLoading="prizeSaving"
      @ok="submitPrize"
      @cancel="prizeModalVisible = false"
      width="480px"
      destroyOnClose
    >
      <a-form :model="prizeForm" :label-col="{span:8}" :wrapper-col="{span:15}">
        <a-form-item label="獎品類型" required>
          <a-select v-model:value="prizeForm.prize_type" style="width:100%">
            <a-select-option value="balance">{{ trans.prizeTypeBalance }}</a-select-option>
            <a-select-option value="points">{{ trans.prizeTypePoints }}</a-select-option>
            <a-select-option value="lottery_ticket">{{ trans.prizeTypeLottery }}</a-select-option>
            <a-select-option value="physical">{{ trans.prizeTypePhysical }}</a-select-option>
            <a-select-option value="empty">{{ trans.prizeTypeEmpty }}</a-select-option>
          </a-select>
        </a-form-item>
        <a-form-item v-if="prizeForm.prize_type !== 'empty'" label="獎品數值" required>
          <a-input-number
            v-model:value="prizeForm.prize_value"
            :min="0"
            :precision="2"
            style="width:100%"
          >
            <template #addonAfter>{{ prizeValueUnit }}</template>
          </a-input-number>
        </a-form-item>
        <a-form-item label="獎品名稱">
          <a-input v-model:value="prizeForm.prize_name" placeholder="選填，實體獎品才需要填寫" />
        </a-form-item>
        <a-form-item label="數量" required>
          <a-input-number v-model:value="prizeForm.quantity" :min="1" style="width:100%">
            <template #addonAfter>個</template>
          </a-input-number>
        </a-form-item>
        <a-form-item label="排序">
          <a-input-number v-model:value="prizeForm.sort" :min="0" style="width:100%" />
        </a-form-item>
      </a-form>
    </a-modal>

    <!-- ── 打碼來源範圍 Modal ─────────────────────────────────────────────────── -->
    <a-modal
      v-model:visible="scopeModalVisible"
      title="打碼來源範圍設定"
      :confirmLoading="scopeSaving"
      @ok="submitScopes"
      @cancel="scopeModalVisible = false"
      width="640px"
      destroyOnClose
    >
      <a-alert
        message="不勾選任何選項，表示所有打碼來源均計算。勾選後只有符合條件的打碼才會累積紅包機會。"
        type="info"
        show-icon
        style="margin-bottom:16px"
      />

      <a-row :gutter="24">
        <a-col :span="12">
          <div class="scope-title"><shop-outlined /> 實體機台類別</div>
          <a-checkbox-group
            v-model:value="scopeMachineIds"
            style="display:flex;flex-direction:column;gap:6px;margin-top:8px"
          >
            <a-checkbox v-for="cat in machineCategoriesOptions" :key="cat.id" :value="cat.id">
              {{ cat.name }}
            </a-checkbox>
          </a-checkbox-group>
          <a-empty v-if="!machineCategoriesOptions.length" description="無機台類別" :image-size="40" />
        </a-col>
        <a-col :span="12">
          <div class="scope-title"><desktop-outlined /> 電子遊戲平台</div>
          <a-checkbox-group
            v-model:value="scopePlatformIds"
            style="display:flex;flex-direction:column;gap:6px;margin-top:8px"
          >
            <a-checkbox v-for="p in gamePlatformsOptions" :key="p.id" :value="p.id">
              {{ p.name }}
            </a-checkbox>
          </a-checkbox-group>
          <a-empty v-if="!gamePlatformsOptions.length" description="無遊戲平台" :image-size="40" />
        </a-col>
      </a-row>
    </a-modal>

    <!-- ── 補發機會 Modal ────────────────────────────────────────────────────── -->
    <a-modal
      v-model:visible="issueChanceModalVisible"
      title="後台補發選包機會"
      :confirmLoading="issueChanceSaving"
      @ok="submitIssueChance"
      @cancel="issueChanceModalVisible = false"
      width="420px"
      destroyOnClose
    >
      <a-form :model="issueChanceForm" :label-col="{span:8}" :wrapper-col="{span:14}">
        <a-form-item label="玩家 UUID" required>
          <a-input v-model:value="issueChanceForm.player_uuid" :placeholder="trans.phPlayerUuid" />
        </a-form-item>
        <a-form-item label="補發次數" required>
          <a-input-number
            v-model:value="issueChanceForm.count"
            :min="1"
            :max="100"
            style="width:100%"
          >
            <template #addonAfter>次</template>
          </a-input-number>
        </a-form-item>
      </a-form>
    </a-modal>
  </div>
</template>

<script>
export default {
  name: 'RedPacketWall',

  props: {
    department_id:     { type: [Number, String], default: 0 },
    machine_categories:{ type: Array, default: () => [] },
    game_platforms:    { type: Array, default: () => [] },
    trans:             { type: Object, default: () => ({}) },
  },

  data() {
    return {
      // 活動列表
      activities:     [],
      activityLoading:false,
      filterStatus:   'all',
      expandedKeys:   [],

      // 獎品配置（按 activity_id 存）
      prizeConfigs:   {},
      prizeLoading:   {},

      // 活動 Drawer
      activityModalVisible: false,
      activitySaving:       false,
      editingActivity:      null,
      activityForm: {
        name:             '',
        description:      '',
        wager_per_chance: 100,
        total_slots:      1000,
        start_at:         null,
        end_at:           null,
      },

      // 獎品 Modal
      prizeModalVisible: false,
      prizeSaving:       false,
      editingPrize:      null,
      currentActivity:   null,
      prizeForm: {
        prize_type:  'balance',
        prize_value: 0,
        prize_name:  '',
        quantity:    1,
        sort:        0,
      },

      // 打碼範圍 Modal
      scopeModalVisible:  false,
      scopeSaving:        false,
      scopeActivityId:    null,
      scopeMachineIds:    [],
      scopePlatformIds:   [],

      // 補發機會 Modal
      issueChanceModalVisible: false,
      issueChanceSaving:       false,
      issueChanceActivityId:   null,
      issueChanceForm: { player_uuid: '', count: 1 },

      // 獎品欄定義（固定，不依賴 trans）
      prizeColumns: [
        { title: '類型',   key: 'prize_type',  dataIndex: 'prize_type',  width: 120 },
        { title: '數值',   dataIndex: 'prize_value', key: 'prize_value', width: 90 },
        { title: '名稱',   dataIndex: 'prize_name',  key: 'prize_name' },
        { title: '數量',   dataIndex: 'quantity',    key: 'quantity',    width: 80 },
        { title: '排序',   dataIndex: 'sort',        key: 'sort',        width: 70 },
        { title: '操作',   key: 'prize_actions', width: 150 },
      ],
    };
  },

  computed: {
    activityColumns() {
      return [
        { title: 'ID',    dataIndex: 'id',    key: 'id',     width: 60 },
        { title: '活動名稱', dataIndex: 'name', key: 'name',  ellipsis: true, minWidth: 140 },
        { title: '狀態',  key: 'status',  width: 100 },
        { title: '領取進度',  key: 'progress', width: 130 },
        { title: '已生成', key: 'generated', width: 70, align: 'center' },
        { title: '開始時間', dataIndex: 'start_at', key: 'start_at', width: 155 },
        { title: '結束時間', dataIndex: 'end_at',   key: 'end_at',   width: 155 },
        { title: '操作',  key: 'actions', width: 460, fixed: 'right' },
      ];
    },
    machineCategoriesOptions() { return this.machine_categories || []; },
    gamePlatformsOptions()     { return this.game_platforms    || []; },
    prizeValueUnit() {
      return { balance: '元', points: '分', lottery_ticket: '張' }[this.prizeForm.prize_type] || '';
    },
    activeCount() { return this.activities.filter(a => a.status === 'active').length; },
    draftCount()  { return this.activities.filter(a => a.status === 'draft').length; },
    endedCount()  { return this.activities.filter(a => a.status === 'ended').length; },
  },

  mounted() {
    this.loadActivities();
  },

  methods: {
    // ── 活動 ────────────────────────────────────────────────────────────────

    async loadActivities() {
      this.activityLoading = true;
      try {
        const res = await this.$request({
          url:    '/ex-admin/addons-webman-controller-ChannelRedPacketActivityController/getActivities',
          method: 'get',
          params: { status: this.filterStatus },
        });
        if (res.code === 200) {
          this.activities = res.data || [];
        } else {
          this.$message.error(res.message || '載入失敗');
        }
      } catch {
        this.$message.error('載入失敗');
      } finally {
        this.activityLoading = false;
      }
    },

    showActivityModal(record = null) {
      this.editingActivity = record;
      this.activityForm = record
        ? {
            name:             record.name,
            description:      record.description || '',
            wager_per_chance: parseFloat(record.wager_per_chance),
            total_slots:      record.total_slots,
            start_at:         record.start_at,
            end_at:           record.end_at,
          }
        : { name: '', description: '', wager_per_chance: 100, total_slots: 1000, start_at: null, end_at: null };
      this.activityModalVisible = true;
    },

    async submitActivity() {
      if (!this.activityForm.name) {
        this.$message.error(this.trans.errNameRequired || '請輸入活動名稱');
        return;
      }
      this.activitySaving = true;
      try {
        const res = await this.$request({
          url:    '/ex-admin/addons-webman-controller-ChannelRedPacketActivityController/saveActivity',
          method: 'post',
          data:   { ...this.activityForm, id: this.editingActivity?.id },
        });
        if (res.code === 200) {
          this.$message.success('儲存成功');
          this.activityModalVisible = false;
          this.loadActivities();
        } else {
          this.$message.error(res.message || '儲存失敗');
        }
      } catch {
        this.$message.error('操作失敗');
      } finally {
        this.activitySaving = false;
      }
    },

    async doDeleteActivity(record) {
      try {
        const res = await this.$request({
          url:    '/ex-admin/addons-webman-controller-ChannelRedPacketActivityController/deleteActivity',
          method: 'post',
          data:   { id: record.id },
        });
        if (res.code === 200) {
          this.$message.success(this.trans.msgDeleteSuccess || '刪除成功');
          this.expandedKeys = this.expandedKeys.filter(k => k !== record.id);
          this.loadActivities();
        } else {
          this.$message.error(res.message || '刪除失敗');
        }
      } catch {
        this.$message.error('操作失敗');
      }
    },

    getActivity(id) {
      return this.activities.find(a => a.id === id) || null;
    },

    statusText(s)  { return { draft:'草稿', active:'進行中', ended:'已結束' }[s] || s; },
    statusColor(s) { return { draft:'default', active:'green', ended:'red' }[s] || 'default'; },
    statusBadge(s) { return { draft:'default', active:'processing', ended:'error' }[s] || 'default'; },

    getDefaultDescription() {
      const wager = parseFloat(this.activityForm.wager_per_chance) || 0;
      const wagerLine = wager > 0
        ? `活動期間，每消費滿 ${wager} 元打碼，即可獲得 1 次抽取紅包的機會，機會累積不清零。`
        : '活動期間，由工作人員依活動規則手動發放抽取紅包的機會。';
      return `🧧 紅包牆活動玩法說明

【參與方式】
${wagerLine}

【領取流程】
獲得機會後，前往紅包牆點擊任意紅包格即可領取，每格先到先得。機會有效期至活動結束為止。

【獎品種類】
• 🎮 遊戲餘額 — 立即入帳，可繼續暢玩使用
• ⭐ 積分 — 累積可至積分商城兌換獎品或優惠
• 🎟 摸獎券 — 可參與定期大型摸獎活動抽好禮
• 🎁 實體獎品 — 請出示憑證至指定地點或聯繫客服安排領取
• 🧧 感謝參與 — 感謝您的熱情，請繼續努力加油！

【溫馨提示】
1. 活動期間如有任何疑問，請聯繫客服人員。
2. 嚴禁任何作弊或不正當行為，一經查獲將取消參與資格。
3. 本活動最終解釋權歸平台所有。`;
    },

    fillDefaultDescription() {
      this.activityForm.description = this.getDefaultDescription();
    },

    generateTooltip(record) {
      if (record.generated_at) return '紅包已生成，無法重複操作';
      if (record.prize_total_qty !== record.total_slots) {
        return `獎品總數 ${record.prize_total_qty} 與機位數 ${record.total_slots} 不符，請先補齊獎品配置`;
      }
      return '';
    },

    // ── 獎品配置 ─────────────────────────────────────────────────────────────

    async onExpand(expanded, record) {
      if (expanded) {
        this.expandedKeys = [...new Set([...this.expandedKeys, record.id])];
        await this.loadPrizeConfigs(record.id);
      } else {
        this.expandedKeys = this.expandedKeys.filter(k => k !== record.id);
      }
    },

    async loadPrizeConfigs(activityId) {
      this.prizeLoading = { ...this.prizeLoading, [activityId]: true };
      try {
        const res = await this.$request({
          url:    '/ex-admin/addons-webman-controller-ChannelRedPacketActivityController/getPrizeConfigs',
          method: 'get',
          params: { activity_id: activityId },
        });
        if (res.code === 200) {
          this.prizeConfigs = { ...this.prizeConfigs, [activityId]: res.data.configs || [] };
        }
      } catch {
        // 載入失敗時保留空陣列，讓展開列顯示空狀態
      } finally {
        this.prizeLoading = { ...this.prizeLoading, [activityId]: false };
      }
    },

    getPrizeTotalQty(activityId) {
      return (this.prizeConfigs[activityId] || []).reduce((s, c) => s + (c.quantity || 0), 0);
    },

    showPrizeModal(activity, cfg = null) {
      this.currentActivity = activity;
      this.editingPrize    = cfg;
      this.prizeForm = cfg
        ? {
            prize_type:  cfg.prize_type,
            prize_value: parseFloat(cfg.prize_value),
            prize_name:  cfg.prize_name || '',
            quantity:    cfg.quantity,
            sort:        cfg.sort || 0,
          }
        : { prize_type: 'balance', prize_value: 0, prize_name: '', quantity: 1, sort: 0 };
      this.prizeModalVisible = true;
    },

    async submitPrize() {
      this.prizeSaving = true;
      try {
        const res = await this.$request({
          url:    '/ex-admin/addons-webman-controller-ChannelRedPacketActivityController/savePrizeConfig',
          method: 'post',
          data:   { ...this.prizeForm, activity_id: this.currentActivity.id, id: this.editingPrize?.id },
        });
        if (res.code === 200) {
          this.$message.success('儲存成功');
          this.prizeModalVisible = false;
          await this.loadPrizeConfigs(this.currentActivity.id);
          await this.loadActivities();
        } else {
          this.$message.error(res.message || '儲存失敗');
        }
      } catch {
        this.$message.error('操作失敗');
      } finally {
        this.prizeSaving = false;
      }
    },

    async doDeletePrizeConfig(cfg, activity) {
      try {
        const res = await this.$request({
          url:    '/ex-admin/addons-webman-controller-ChannelRedPacketActivityController/deletePrizeConfig',
          method: 'post',
          data:   { id: cfg.id },
        });
        if (res.code === 200) {
          this.$message.success('刪除成功');
          await this.loadPrizeConfigs(activity.id);
          await this.loadActivities();
        } else {
          this.$message.error(res.message);
        }
      } catch {
        this.$message.error('操作失敗');
      }
    },

    prizeTypeText(t) {
      return {
        balance:'遊戲餘額', points:'積分', lottery_ticket:'摸獎券',
        physical:'實體獎品', empty:'空紅包',
      }[t] || t;
    },
    prizeTypeColor(t) {
      return { balance:'green', points:'blue', lottery_ticket:'purple', physical:'orange', empty:'default' }[t] || 'default';
    },

    // ── 生成紅包 ─────────────────────────────────────────────────────────────

    async doGenerate(record) {
      try {
        const res = await this.$request({
          url:    '/ex-admin/addons-webman-controller-ChannelRedPacketActivityController/generateSlots',
          method: 'post',
          data:   { activity_id: record.id },
        });
        if (res.code === 200) {
          this.$message.success(this.trans.msgGenerateSuccess || '生成成功');
          this.loadActivities();
        } else {
          this.$message.error(res.message);
        }
      } catch {
        this.$message.error('操作失敗');
      }
    },

    // ── 結束活動 ─────────────────────────────────────────────────────────────

    async doEndActivity(record) {
      try {
        const res = await this.$request({
          url:    '/ex-admin/addons-webman-controller-ChannelRedPacketActivityController/endActivity',
          method: 'post',
          data:   { activity_id: record.id },
        });
        if (res.code === 200) {
          this.$message.success(this.trans.msgEndSuccess || '活動已結束');
          this.loadActivities();
        } else {
          this.$message.error(res.message);
        }
      } catch {
        this.$message.error('操作失敗');
      }
    },

    // ── 打碼範圍 ─────────────────────────────────────────────────────────────

    async showScopeModal(record) {
      this.scopeActivityId  = record.id;
      this.scopeMachineIds  = [];
      this.scopePlatformIds = [];
      try {
        const res = await this.$request({
          url:    '/ex-admin/addons-webman-controller-ChannelRedPacketActivityController/getWagerScopes',
          method: 'get',
          params: { activity_id: record.id },
        });
        if (res.code === 200) {
          (res.data || []).forEach(scope => {
            if (scope.scope_type === 'machine_category') this.scopeMachineIds.push(Number(scope.ref_id));
            else if (scope.scope_type === 'game_platform') this.scopePlatformIds.push(Number(scope.ref_id));
          });
        }
      } catch {
        this.$message.error('載入打碼範圍失敗');
      }
      this.scopeModalVisible = true;
    },

    async submitScopes() {
      this.scopeSaving = true;
      try {
        const scopes = [
          ...this.scopeMachineIds.map(id  => ({ scope_type: 'machine_category', ref_id: id, game_ids: null })),
          ...this.scopePlatformIds.map(id => ({ scope_type: 'game_platform',    ref_id: id, game_ids: null })),
        ];
        const res = await this.$request({
          url:    '/ex-admin/addons-webman-controller-ChannelRedPacketActivityController/saveWagerScopes',
          method: 'post',
          data:   { activity_id: this.scopeActivityId, scopes },
        });
        if (res.code === 200) {
          this.$message.success(this.trans.msgSaveScopeSuccess || '打碼範圍設定成功');
          this.scopeModalVisible = false;
        } else {
          this.$message.error(res.message);
        }
      } catch {
        this.$message.error('操作失敗');
      } finally {
        this.scopeSaving = false;
      }
    },

    // ── 補發機會 ─────────────────────────────────────────────────────────────

    showIssueChanceModal(record) {
      this.issueChanceActivityId = record.id;
      this.issueChanceForm       = { player_uuid: '', count: 1 };
      this.issueChanceModalVisible = true;
    },

    async submitIssueChance() {
      if (!this.issueChanceForm.player_uuid) {
        this.$message.error('請輸入玩家 UUID');
        return;
      }
      this.issueChanceSaving = true;
      try {
        const res = await this.$request({
          url:    '/ex-admin/addons-webman-controller-ChannelRedPacketActivityController/issueChance',
          method: 'post',
          data:   {
            activity_id: this.issueChanceActivityId,
            player_uuid: this.issueChanceForm.player_uuid,
            count:       this.issueChanceForm.count,
          },
        });
        if (res.code === 200) {
          this.$message.success(this.trans.msgIssueChanceSuccess || '機會補發成功');
          this.issueChanceModalVisible = false;
        } else {
          this.$message.error(res.message);
        }
      } catch {
        this.$message.error('操作失敗');
      } finally {
        this.issueChanceSaving = false;
      }
    },
  },
};
</script>

<style scoped>
.red-packet-wall-page { padding: 0; }

/* 工具列 */
.toolbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 8px;
}
.stats-bar { margin-left: auto; }
.stat-chip {
  display: inline-block;
  padding: 2px 10px;
  border-radius: 10px;
  font-size: 12px;
  font-weight: 500;
  line-height: 20px;
}
.stat-chip.total   { background: #f0f0f0; color: #595959; }
.stat-chip.active  { background: #e6f7ff; color: #1890ff; border: 1px solid #91d5ff; }
.stat-chip.draft   { background: #fafafa; color: #8c8c8c; border: 1px solid #d9d9d9; }
.stat-chip.ended   { background: #fff1f0; color: #cf1322; border: 1px solid #ffa39e; }

/* 進度欄 */
.progress-cell { min-width: 110px; }
.progress-text { display: flex; align-items: baseline; gap: 2px; line-height: 1.4; }
.progress-text .claimed { font-weight: 600; font-size: 13px; color: #262626; }
.progress-text .separator { color: #bfbfbf; font-size: 11px; }
.progress-text .total { font-size: 11px; color: #8c8c8c; }

/* 操作欄 */
.action-block { display: flex; flex-direction: column; padding: 2px 0; }

/* 展開：獎品配置 */
.prize-config-panel { background: #fafafa; padding: 12px 16px; border-radius: 6px; }
.panel-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; }
.panel-title  { font-size: 13px; color: #262626; display: flex; align-items: center; flex-wrap: wrap; gap: 4px; }
.qty-ok   { font-weight: 600; color: #52c41a; }
.qty-warn { font-weight: 600; color: #fa8c16; }

/* 活動 Drawer */
.field-hint   { font-size: 11px; color: #8c8c8c; margin-top: 3px; }
.desc-toolbar { display: flex; justify-content: space-between; align-items: center; }
.desc-hint    { font-size: 12px; color: #8c8c8c; }
.drawer-footer {
  position: absolute;
  right: 0;
  bottom: 0;
  width: 100%;
  border-top: 1px solid #e8e8e8;
  padding: 10px 16px;
  background: #fff;
  text-align: right;
}

/* 打碼範圍 Modal */
.scope-title { font-weight: 600; margin-bottom: 8px; color: #444; font-size: 13px; }
</style>
