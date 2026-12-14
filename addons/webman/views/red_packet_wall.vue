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
        <a-button @click="loadActivities"><reload-outlined /> {{ trans.refresh }}</a-button>
        <a-button type="primary" @click="showActivityModal()"><plus-outlined /> {{ trans.createActivity }}</a-button>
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
      :scroll="{ x: 1200 }"
    >
      <template #bodyCell="{ column, record }">
        <template v-if="column.key === 'status'">
          <a-tag :color="statusColor(record.status)">{{ statusText(record.status) }}</a-tag>
        </template>
        <template v-if="column.key === 'generated'">
          <a-tag v-if="record.generated_at" color="green">已生成</a-tag>
          <a-tag v-else color="default">未生成</a-tag>
        </template>
        <template v-if="column.key === 'progress'">
          {{ record.real_claimed_count || 0 }} / {{ record.total_slots }}
        </template>
        <template v-if="column.key === 'actions'">
          <a-space wrap>
            <a-button size="small" @click="showActivityModal(record)">{{ trans.edit }}</a-button>
            <a-button
              size="small"
              type="primary"
              ghost
              @click="showPrizeModal(record)"
              :disabled="!!record.generated_at"
            >{{ trans.addPrize }}</a-button>
            <a-popconfirm
              :title="trans.confirmGenerate"
              :disabled="!!record.generated_at || record.prize_total_qty !== record.total_slots"
              @confirm="doGenerate(record)"
            >
              <a-button
                size="small"
                type="primary"
                :disabled="!!record.generated_at || record.prize_total_qty !== record.total_slots"
              >{{ trans.generate }}</a-button>
            </a-popconfirm>
            <a-button size="small" @click="showScopeModal(record)">打碼範圍</a-button>
            <a-button
              size="small"
              :disabled="record.status !== 'active'"
              @click="showIssueChanceModal(record)"
            >{{ trans.issueChance }}</a-button>
            <a-popconfirm
              :title="trans.confirmEnd"
              :disabled="record.status === 'ended' || record.status === 'draft'"
              @confirm="doEndActivity(record)"
            >
              <a-button size="small" danger :disabled="record.status === 'ended' || record.status === 'draft'">
                {{ trans.end }}
              </a-button>
            </a-popconfirm>
            <a-popconfirm
              :title="trans.confirmDelete"
              :disabled="record.status === 'active'"
              @confirm="doDeleteActivity(record)"
            >
              <a-button size="small" danger :disabled="record.status === 'active'">{{ trans.delete }}</a-button>
            </a-popconfirm>
          </a-space>
        </template>
      </template>

      <!-- 展開：獎品配置 -->
      <template #expandedRowRender="{ record }">
        <div class="prize-config-panel">
          <div class="panel-header">
            <span style="font-weight:600">
              獎品配置 — 合計 {{ getPrizeTotalQty(record.id) }} / {{ record.total_slots }} 個
              <a-tag v-if="getPrizeTotalQty(record.id) === record.total_slots" color="green" style="margin-left:4px">數量符合</a-tag>
              <a-tag v-else color="orange" style="margin-left:4px">尚差 {{ record.total_slots - getPrizeTotalQty(record.id) }} 個</a-tag>
            </span>
            <a-button
              v-if="!record.generated_at"
              type="dashed"
              size="small"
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
                  <a-button size="small" @click="showPrizeModal(getActivity(cfg.activity_id), cfg)">{{ trans.edit }}</a-button>
                  <a-popconfirm title="確定刪除此獎品配置？" @confirm="doDeletePrizeConfig(cfg, getActivity(cfg.activity_id))">
                    <a-button size="small" danger>{{ trans.delete }}</a-button>
                  </a-popconfirm>
                </a-space>
                <span v-else style="color:#999">已鎖定</span>
              </template>
            </template>
          </a-table>
        </div>
      </template>
    </a-table>

    <!-- ── 活動 Modal ───────────────────────────────────────────────────────── -->
    <a-modal
      v-model:visible="activityModalVisible"
      :title="editingActivity ? trans.edit : trans.createActivity"
      :confirmLoading="activitySaving"
      @ok="submitActivity"
      @cancel="activityModalVisible = false"
      width="520px"
      destroyOnClose
    >
      <a-form :model="activityForm" :label-col="{span:8}" :wrapper-col="{span:15}">
        <a-form-item :label="trans.fieldName" required>
          <a-input v-model:value="activityForm.name" :placeholder="trans.phName" />
        </a-form-item>
        <a-form-item :label="trans.fieldWagerPerChance">
          <a-input-number
            v-model:value="activityForm.wager_per_chance"
            :min="0"
            :precision="2"
            style="width:100%"
            :disabled="!!editingActivity && !!editingActivity.generated_at"
            addon-after="元/次"
          />
          <div style="font-size:12px;color:#999;margin-top:2px">設為 0 表示不透過打碼觸發</div>
        </a-form-item>
        <a-form-item :label="trans.fieldTotalSlots" required>
          <a-input-number
            v-model:value="activityForm.total_slots"
            :min="1"
            :placeholder="trans.phTotalSlots"
            style="width:100%"
            :disabled="!!editingActivity && !!editingActivity.generated_at"
          />
        </a-form-item>
        <a-form-item :label="trans.fieldStartAt">
          <a-date-picker
            v-model:value="activityForm.start_at"
            showTime
            format="YYYY-MM-DD HH:mm:ss"
            valueFormat="YYYY-MM-DD HH:mm:ss"
            style="width:100%"
          />
        </a-form-item>
        <a-form-item :label="trans.fieldEndAt">
          <a-date-picker
            v-model:value="activityForm.end_at"
            showTime
            format="YYYY-MM-DD HH:mm:ss"
            valueFormat="YYYY-MM-DD HH:mm:ss"
            style="width:100%"
          />
        </a-form-item>
      </a-form>
    </a-modal>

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
            :addon-after="prizeValueUnit"
          />
        </a-form-item>
        <a-form-item label="獎品名稱">
          <a-input v-model:value="prizeForm.prize_name" placeholder="選填，實體獎品才需要填寫" />
        </a-form-item>
        <a-form-item label="數量" required>
          <a-input-number v-model:value="prizeForm.quantity" :min="1" style="width:100%" addon-after="個" />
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
            addon-after="次"
          />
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

      // 活動 Modal
      activityModalVisible: false,
      activitySaving:       false,
      editingActivity:      null,
      activityForm: {
        name:             '',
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
        { title: 'ID',    dataIndex: 'id',    key: 'id',     width: 70 },
        { title: '活動名稱', dataIndex: 'name', key: 'name',  ellipsis: true },
        { title: '狀態',  key: 'status',  width: 90 },
        { title: '進度',  key: 'progress', width: 100 },
        { title: '已生成', key: 'generated', width: 85 },
        { title: '開始時間', dataIndex: 'start_at', key: 'start_at', width: 155 },
        { title: '結束時間', dataIndex: 'end_at',   key: 'end_at',   width: 155 },
        { title: '操作',  key: 'actions', width: 420, fixed: 'right' },
      ];
    },
    machineCategoriesOptions() { return this.machine_categories || []; },
    gamePlatformsOptions()     { return this.game_platforms    || []; },
    prizeValueUnit() {
      return { balance: '元', points: '分', lottery_ticket: '張' }[this.prizeForm.prize_type] || '';
    },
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
            wager_per_chance: parseFloat(record.wager_per_chance),
            total_slots:      record.total_slots,
            start_at:         record.start_at,
            end_at:           record.end_at,
          }
        : { name: '', wager_per_chance: 100, total_slots: 1000, start_at: null, end_at: null };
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
.red-packet-wall-page  { padding: 0; }
.toolbar               { display: flex; align-items: center; }
.prize-config-panel    { background: #fafafa; padding: 12px; border-radius: 4px; }
.panel-header          { display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; }
.scope-title           { font-weight: 600; margin-bottom: 8px; color: #444; font-size: 13px; }
</style>
