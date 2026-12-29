<template>
  <div class="msa-page">
    <div class="msa-toolbar">
      <a-space>
        <a-select v-model:value="filterStatus" style="width:120px" @change="loadActivities">
          <a-select-option value="all">{{ trans.statusAll }}</a-select-option>
          <a-select-option value="1">{{ trans.statusEnabled }}</a-select-option>
          <a-select-option value="0">{{ trans.statusDisabled }}</a-select-option>
        </a-select>
        <a-button :loading="loading" @click="loadActivities">
          <reload-outlined /> {{ trans.refresh }}
        </a-button>
        <a-button type="primary" @click="openModal()">
          <plus-outlined /> {{ trans.createActivity }}
        </a-button>
      </a-space>
      <div class="msa-stats">
        <span class="msa-chip">{{ trans.statusAll }} {{ activities.length }}</span>
        <span class="msa-chip msa-chip-on" v-if="enabledCount">{{ trans.statusEnabled }} {{ enabledCount }}</span>
      </div>
    </div>

    <a-empty v-if="!loading && !activities.length" :description="trans.ui.emptyTip" style="margin-top:60px">
      <a-button type="primary" @click="openModal()">
        <plus-outlined /> {{ trans.createActivity }}
      </a-button>
    </a-empty>

    <a-row v-else :gutter="[20, 20]" style="margin-top:16px">
      <a-col v-for="item in activities" :key="item.id" :xs="24" :md="12" :xl="8">
        <a-card :body-style="{ padding: '18px 20px' }" class="msa-card">
          <template #title>
            <div class="msa-card-title">
              <a-tag :color="item.status == 1 ? 'green' : 'red'">
                {{ item.status == 1 ? trans.statusEnabled : trans.statusDisabled }}
              </a-tag>
              <span class="msa-name">{{ item.name }}</span>
            </div>
          </template>
          <template #extra>
            <a-space :size="4">
              <a-button type="link" size="small" @click="openModal(item)">
                <edit-outlined /> {{ trans.edit }}
              </a-button>
              <a-popconfirm
                v-if="item.status != 1"
                :title="trans.ui.confirmEnable"
                @confirm="toggleStatus(item, 1)"
              >
                <a-button type="link" size="small">{{ trans.enable }}</a-button>
              </a-popconfirm>
              <a-popconfirm
                v-else
                :title="trans.ui.confirmDisable"
                @confirm="toggleStatus(item, 0)"
              >
                <a-button type="link" size="small" danger>{{ trans.disable }}</a-button>
              </a-popconfirm>
              <a-popconfirm :title="trans.ui.confirmDelete" @confirm="doDelete(item)">
                <a-button type="link" size="small" danger :disabled="item.status == 1">
                  <delete-outlined /> {{ trans.delete }}
                </a-button>
              </a-popconfirm>
            </a-space>
          </template>

          <div class="msa-meta">
            <div class="msa-row">
              <span class="msa-label">{{ trans.fieldSource }}</span>
              <a-tag :color="item.machine_source == 2 ? 'purple' : 'blue'">
                {{ item.machine_source == 2 ? trans.sourceOffline : trans.sourceOnline }}
              </a-tag>
            </div>
            <div class="msa-row">
              <span class="msa-label">{{ trans.fieldCategory }}</span>
              <span>{{ item.category_name || '-' }}</span>
            </div>
            <div class="msa-row">
              <span class="msa-label">{{ trans.fieldStores }}</span>
              <a-tooltip :title="storeNames(item).join('、')">
                <span>{{ storeSummary(item) }}</span>
              </a-tooltip>
            </div>
            <div class="msa-row">
              <span class="msa-label">{{ trans.fieldThreshold }}</span>
              <span>每 {{ item.spin_threshold }} {{ trans.ui.unitSpin }}：{{ rewardSummary(item) }}</span>
            </div>
            <div class="msa-row">
              <span class="msa-label">{{ trans.ui.periodLabel }}</span>
              <span>{{ periodText(item) }}</span>
            </div>
            <div class="msa-row msa-stat-row">
              <span class="msa-label">累計</span>
              <span>
                {{ item.reward_count || 0 }} 次 / {{ trans.ui.unitPoints }} {{ fmt(item.reward_points_sum) }}
                / {{ trans.ui.unitBalance }} {{ fmt(item.reward_amount_sum) }}
              </span>
            </div>
          </div>
        </a-card>
      </a-col>
    </a-row>

    <a-drawer
      v-model:visible="modalVisible"
      :title="editingActivity ? trans.edit : trans.createActivity"
      width="640"
      :body-style="{ paddingBottom: '80px' }"
      placement="right"
      destroyOnClose
      @close="modalVisible = false"
    >
      <a-form :model="form" layout="vertical">
        <a-form-item :label="trans.fieldName" required>
          <a-input v-model:value="form.name" :placeholder="trans.phName" :maxlength="100" />
        </a-form-item>

        <a-form-item :label="trans.fieldSource" required>
          <a-radio-group v-model:value="form.machine_source" @change="onSourceChange">
            <a-radio :value="1">{{ trans.sourceOnline }}</a-radio>
            <a-radio :value="2">{{ trans.sourceOffline }}</a-radio>
          </a-radio-group>
        </a-form-item>

        <a-form-item :label="trans.fieldCategory" required>
          <a-select
            v-model:value="form.machine_cate_id"
            style="width:100%"
            show-search
            option-filter-prop="title"
            :placeholder="trans.ui.selectCategory"
          >
            <a-select-option
              v-for="c in filteredCategories"
              :key="c.id"
              :value="c.id"
              :title="c.name"
            >{{ c.name }}</a-select-option>
          </a-select>
          <div class="msa-hint">{{ trans.ui.categoryHint }}</div>
        </a-form-item>

        <a-form-item :label="trans.fieldStores" required>
          <a-select
            v-model:value="form.store_ids"
            mode="multiple"
            style="width:100%"
            show-search
            option-filter-prop="title"
            :placeholder="trans.ui.selectStores"
          >
            <a-select-option v-for="s in stores" :key="s.id" :value="s.id" :title="s.name">
              {{ s.name }}
            </a-select-option>
          </a-select>
          <div class="msa-hint">{{ trans.ui.storesHint }}</div>
        </a-form-item>

        <a-row :gutter="16">
          <a-col :span="12">
            <a-form-item :label="trans.fieldThreshold" required>
              <a-input-number
                v-model:value="form.spin_threshold"
                :min="1"
                :precision="0"
                style="width:100%"
                :addon-after="trans.ui.unitSpin"
              />
            </a-form-item>
          </a-col>
        </a-row>
        <div class="msa-hint" style="margin-top:-12px;margin-bottom:14px">{{ trans.ui.thresholdHint }}</div>

        <a-form-item :label="trans.fieldRewardType" required>
          <a-radio-group v-model:value="form.reward_type">
            <a-radio :value="1">{{ trans.rewardTypePoints }}</a-radio>
            <a-radio :value="2">{{ trans.rewardTypeBalance }}</a-radio>
            <a-radio :value="3">{{ trans.rewardTypeBoth }}</a-radio>
          </a-radio-group>
          <div class="msa-hint">{{ trans.ui.rewardHint }}</div>
        </a-form-item>

        <a-row :gutter="16">
          <a-col :span="12" v-if="showPointsInput">
            <a-form-item :label="trans.fieldRewardPoints" required>
              <a-input-number
                v-model:value="form.reward_points"
                :min="0.01"
                :precision="2"
                style="width:100%"
                :addon-after="trans.ui.unitPoints"
                :placeholder="trans.phPoints"
              />
            </a-form-item>
          </a-col>
          <a-col :span="12" v-if="showBalanceInput">
            <a-form-item :label="trans.fieldRewardAmount" required>
              <a-input-number
                v-model:value="form.reward_amount"
                :min="0.01"
                :precision="2"
                style="width:100%"
                :addon-after="trans.ui.unitBalance"
                :placeholder="trans.phAmount"
              />
            </a-form-item>
          </a-col>
        </a-row>

        <a-row :gutter="16">
          <a-col :span="12">
            <a-form-item :label="trans.fieldStartTime">
              <a-date-picker
                v-model:value="form.start_time"
                show-time
                format="YYYY-MM-DD HH:mm:ss"
                value-format="YYYY-MM-DD HH:mm:ss"
                style="width:100%"
                :placeholder="trans.ui.immediate"
              />
            </a-form-item>
          </a-col>
          <a-col :span="12">
            <a-form-item :label="trans.fieldEndTime">
              <a-date-picker
                v-model:value="form.end_time"
                show-time
                format="YYYY-MM-DD HH:mm:ss"
                value-format="YYYY-MM-DD HH:mm:ss"
                style="width:100%"
                :placeholder="trans.ui.longTerm"
              />
            </a-form-item>
          </a-col>
        </a-row>

        <a-form-item :label="trans.fieldStatus">
          <a-switch
            v-model:checked="statusChecked"
            checked-children="ON"
            un-checked-children="OFF"
          />
        </a-form-item>
      </a-form>

      <div class="msa-drawer-footer">
        <a-button @click="modalVisible = false" style="margin-right:8px">{{ trans.cancel }}</a-button>
        <a-button type="primary" :loading="saving" @click="submitActivity">{{ trans.save }}</a-button>
      </div>
    </a-drawer>
  </div>
</template>

<script>
export default {
  name: 'MachineSpinActivity',
  props: {
    department_id:       { type: [Number, String], default: 0 },
    machine_categories:  { type: Array, default: () => [] },
    stores:              { type: Array, default: () => [] },
    trans:               { type: Object, default: () => ({}) },
  },
  data() {
    return {
      loading: false,
      activities: [],
      filterStatus: 'all',
      modalVisible: false,
      saving: false,
      editingActivity: null,
      form: {
        name: '',
        machine_source: 1,
        machine_cate_id: null,
        store_ids: [],
        spin_threshold: 100,
        reward_type: 1,
        reward_points: 50,
        reward_amount: 0,
        start_time: null,
        end_time: null,
        status: 0,
      },
    };
  },
  computed: {
    enabledCount() {
      return this.activities.filter(a => Number(a.status) === 1).length;
    },
    filteredCategories() {
      return (this.machine_categories || []).filter(c => Number(c.machine_source) === Number(this.form.machine_source));
    },
    showPointsInput() {
      return Number(this.form.reward_type) === 1 || Number(this.form.reward_type) === 3;
    },
    showBalanceInput() {
      return Number(this.form.reward_type) === 2 || Number(this.form.reward_type) === 3;
    },
    statusChecked: {
      get() { return Number(this.form.status) === 1; },
      set(v) { this.form.status = v ? 1 : 0; },
    },
  },
  mounted() {
    this.loadActivities();
  },
  methods: {
    async loadActivities() {
      this.loading = true;
      try {
        const res = await this.$request({
          url: '/ex-admin/addons-webman-controller-ChannelMachineSpinActivityController/getActivities',
          method: 'get',
          params: { status: this.filterStatus },
        });
        if (res.code === 200) {
          this.activities = res.data || [];
        } else {
          this.$message.error(res.message || this.trans.ui.loadFailed);
        }
      } catch (e) {
        this.$message.error(e.message || this.trans.ui.loadFailed);
      } finally {
        this.loading = false;
      }
    },
    onSourceChange() {
      const valid = this.filteredCategories.some(c => c.id === this.form.machine_cate_id);
      if (!valid) {
        this.form.machine_cate_id = null;
      }
    },
    openModal(record = null) {
      this.editingActivity = record;
      if (record) {
        const storeIds = (record.stores_info || []).map(s => s.id);
        this.form = {
          name: record.name || '',
          machine_source: Number(record.machine_source) || 1,
          machine_cate_id: Number(record.machine_cate_id) || null,
          store_ids: storeIds.length ? storeIds : (record.stores || []).map(s => Number(s.store_admin_id)),
          spin_threshold: Number(record.spin_threshold) || 1,
          reward_type: Number(record.reward_type) || 1,
          reward_points: Number(record.reward_points) || 0,
          reward_amount: Number(record.reward_amount) || 0,
          start_time: record.start_time || null,
          end_time: record.end_time || null,
          status: Number(record.status) || 0,
        };
      } else {
        this.form = {
          name: '',
          machine_source: 1,
          machine_cate_id: null,
          store_ids: [],
          spin_threshold: 100,
          reward_type: 1,
          reward_points: 50,
          reward_amount: 0,
          start_time: null,
          end_time: null,
          status: 0,
        };
      }
      this.modalVisible = true;
    },
    async submitActivity() {
      if (!this.form.name) {
        this.$message.error(this.trans.fieldName);
        return;
      }
      if (!this.form.machine_cate_id) {
        this.$message.error(this.trans.ui.selectCategory);
        return;
      }
      if (!this.form.store_ids || !this.form.store_ids.length) {
        this.$message.error(this.trans.ui.selectStores);
        return;
      }
      if (!this.form.spin_threshold || this.form.spin_threshold < 1) {
        this.$message.error(this.trans.fieldThreshold);
        return;
      }
      this.saving = true;
      try {
        const res = await this.$request({
          url: '/ex-admin/addons-webman-controller-ChannelMachineSpinActivityController/saveActivity',
          method: 'post',
          data: { ...this.form, id: this.editingActivity ? this.editingActivity.id : 0 },
        });
        if (res.code === 200) {
          this.$message.success(this.trans.ui.saveSuccess);
          this.modalVisible = false;
          this.loadActivities();
        } else {
          this.$message.error(res.message || this.trans.ui.opFailed);
        }
      } catch (e) {
        this.$message.error(e.message || this.trans.ui.opFailed);
      } finally {
        this.saving = false;
      }
    },
    async toggleStatus(item, status) {
      try {
        const res = await this.$request({
          url: '/ex-admin/addons-webman-controller-ChannelMachineSpinActivityController/toggleStatus',
          method: 'post',
          data: { id: item.id, status },
        });
        if (res.code === 200) {
          this.$message.success(res.message || this.trans.ui.saveSuccess);
          this.loadActivities();
        } else {
          this.$message.error(res.message || this.trans.ui.opFailed);
        }
      } catch (e) {
        this.$message.error(e.message || this.trans.ui.opFailed);
      }
    },
    async doDelete(item) {
      try {
        const res = await this.$request({
          url: '/ex-admin/addons-webman-controller-ChannelMachineSpinActivityController/deleteActivity',
          method: 'post',
          data: { id: item.id },
        });
        if (res.code === 200) {
          this.$message.success(res.message || this.trans.ui.deleteSuccess);
          this.loadActivities();
        } else {
          this.$message.error(res.message || this.trans.ui.opFailed);
        }
      } catch (e) {
        this.$message.error(e.message || this.trans.ui.opFailed);
      }
    },
    fmt(v) {
      return Number(v || 0).toFixed(2);
    },
    rewardSummary(item) {
      const parts = [];
      const type = Number(item.reward_type);
      if (type === 1 || type === 3) {
        parts.push(this.fmt(item.reward_points) + ' ' + this.trans.ui.unitPoints);
      }
      if (type === 2 || type === 3) {
        parts.push(this.fmt(item.reward_amount) + ' ' + this.trans.ui.unitBalance);
      }
      return parts.join(' + ');
    },
    storeNames(item) {
      return (item.stores_info || []).map(s => s.name);
    },
    storeSummary(item) {
      const names = this.storeNames(item);
      if (!names.length) return '-';
      if (names.length <= 3) return names.join('、');
      return names.slice(0, 3).join('、') + ' … (+' + (names.length - 3) + ')';
    },
    periodText(item) {
      const start = item.start_time || this.trans.ui.immediate;
      const end = item.end_time || this.trans.ui.longTerm;
      return start + ' ~ ' + end;
    },
  },
};
</script>

<style scoped>
.msa-page { padding: 4px 0; }
.msa-toolbar {
  display: flex; align-items: center; justify-content: space-between;
  background: #fff; padding: 14px 18px; border-radius: 10px;
  box-shadow: 0 1px 4px rgba(0, 0, 0, 0.06);
}
.msa-stats { display: flex; gap: 8px; }
.msa-chip { background: #f0f5ff; color: #2f54eb; border-radius: 12px; padding: 2px 10px; font-size: 12px; }
.msa-chip-on { background: #f6ffed; color: #389e0d; }
.msa-card { border-radius: 10px; height: 100%; transition: box-shadow .2s; }
.msa-card:hover { box-shadow: 0 4px 16px rgba(0, 0, 0, 0.10); }
.msa-card-title { display: flex; align-items: center; gap: 6px; }
.msa-name { font-weight: 600; font-size: 15px; }
.msa-meta { display: flex; flex-direction: column; gap: 8px; font-size: 13px; }
.msa-row { display: flex; align-items: flex-start; gap: 10px; line-height: 1.6; }
.msa-label { color: #8c8c8c; min-width: 70px; flex-shrink: 0; }
.msa-stat-row { border-top: 1px dashed #f0f0f0; padding-top: 8px; margin-top: 2px; color: #595959; }
.msa-hint { font-size: 12px; color: #999; line-height: 1.5; margin-top: 4px; }
.msa-drawer-footer {
  position: absolute; left: 0; right: 0; bottom: 0; padding: 12px 24px;
  background: #fff; border-top: 1px solid #f0f0f0; text-align: right; z-index: 10;
}
</style>
