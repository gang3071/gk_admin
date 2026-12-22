<template>
  <div class="rpw-page">
    <!-- 工具列 Panel -->
    <div class="rpw-header-panel">
    <div class="rpw-toolbar">
      <a-space>
        <a-select v-model:value="filterStatus" style="width:110px" @change="loadActivities">
          <a-select-option value="all">{{ trans.statusAll }}</a-select-option>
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
      <a-space class="rpw-stats" v-if="activities.length">
        <span class="rpw-chip rpw-chip-all">{{ trans.statusAll }} {{ activities.length }}</span>
        <span class="rpw-chip rpw-chip-on" v-if="activeCount">{{ trans.statusActive }} {{ activeCount }}</span>
        <span class="rpw-chip rpw-chip-dr" v-if="draftCount">{{ trans.statusDraft }} {{ draftCount }}</span>
        <span class="rpw-chip rpw-chip-ed" v-if="endedCount">{{ trans.statusEnded }} {{ endedCount }}</span>
      </a-space>
    </div>
    </div><!-- /rpw-header-panel -->

    <!-- 活動列表 -->
    <!-- 空狀態 -->
    <a-empty
      v-if="!activityLoading && !activities.length"
      :description="trans.ui.emptyTip"
      style="margin-top:60px"
    >
      <a-button type="primary" @click="showActivityModal()">
        <plus-outlined /> {{ trans.createActivity }}
      </a-button>
    </a-empty>

    <!-- 卡片列表 -->
    <a-row v-else :gutter="[24, 24]" style="margin-top:16px">
      <a-col
        v-for="activity in activities"
        :key="activity.id"
        :xs="24"
        :sm="24"
        :md="24"
        :lg="12"
        :xl="12"
        :xxl="8"
      >
        <a-card
          hoverable
          :class="['rpw-card', 'rpw-card--' + activity.status]"
          :body-style="{ padding: '20px 24px' }"
        >
          <!-- 宣傳圖 -->
          <template v-if="activity.banner_url" #cover>
            <img :src="activity.banner_url" class="rpw-card-cover" />
          </template>

          <!-- 卡片標題 -->
          <template #title>
            <div class="rpw-card-head">
              <a-tag :color="statusColor(activity.status)" style="margin-right:4px">
                {{ statusText(activity.status) }}
              </a-tag>
              <a-tag v-if="wagerStatusInfo(activity)" :color="wagerStatusInfo(activity).color" style="margin-right:4px">
                {{ wagerStatusInfo(activity).text }}
              </a-tag>
              <span class="rpw-card-name">{{ activity.name }}</span>
              <check-circle-outlined
                v-if="activity.generated_at"
                style="margin-left:6px;color:#52c41a;font-size:14px"
                :title="trans.ui.tooltipGenerated"
              />
            </div>
          </template>

          <!-- 下拉選單（非破壞性操作） -->
          <template #extra>
            <a-dropdown :trigger="['click']" @click.stop>
              <a-button type="text" size="small"><ellipsis-outlined /></a-button>
              <template #overlay>
                <a-menu @click="(e) => handleCardMenu(e, activity)">
                  <a-menu-item key="edit">
                    <edit-outlined /> {{ trans.edit }}
                  </a-menu-item>
                  <a-menu-item key="scope">
                    <control-outlined /> {{ trans.ui.menuScope }}
                  </a-menu-item>
                  <a-menu-item key="issue" :disabled="activity.status !== 'active'">
                    <send-outlined /> {{ trans.issueChance }}
                  </a-menu-item>
                  <a-menu-item key="inject" :disabled="activity.status !== 'active'">
                    <gift-outlined /> {{ trans.injectPrize }}
                  </a-menu-item>
                  <a-menu-item key="wall" :disabled="!activity.generated_at">
                    <appstore-outlined /> {{ trans.viewSlots }}
                  </a-menu-item>
                  <a-menu-item key="chances" :disabled="!activity.generated_at">
                    <team-outlined /> {{ trans.playerChances }}
                  </a-menu-item>
                  <a-menu-item key="records">
                    <file-text-outlined /> {{ trans.ui.menuRecords }}
                  </a-menu-item>
                </a-menu>
              </template>
            </a-dropdown>
          </template>

          <!-- 卡片主體 -->
          <div class="rpw-card-body">

            <!-- 領取進度塊 -->
            <div class="rpw-prog-block">
              <div class="rpw-prog-header">
                <span class="rpw-prog-label">{{ trans.ui.progressLabel }}</span>
                <span class="rpw-prog-pct-badge">
                  {{ activity.total_slots ? Math.round((activity.real_claimed_count || 0) / activity.total_slots * 100) : 0 }}%
                </span>
              </div>
              <div class="rpw-prog-nums-row">
                <strong class="rpw-prog-claimed">{{ activity.real_claimed_count || 0 }}</strong>
                <span class="rpw-prog-denom"> / {{ activity.total_slots }} {{ trans.ui.slotUnit }}</span>
              </div>
              <a-progress
                :percent="activity.total_slots ? Math.round((activity.real_claimed_count || 0) / activity.total_slots * 100) : 0"
                :show-info="false"
                size="small"
                :stroke-color="(activity.real_claimed_count || 0) >= activity.total_slots ? '#52c41a' : '#ff4d4f'"
                style="margin-top:4px;margin-bottom:14px"
              />
            </div>

            <!-- 2 欄資訊格栅 -->
            <div class="rpw-meta-grid">
              <div class="rpw-meta-cell">
                <span class="rpw-meta-cell-lbl">{{ trans.ui.wagerLabel }}</span>
                <span class="rpw-meta-cell-val">{{ parseFloat(activity.wager_per_chance) > 0 ? parseFloat(activity.wager_per_chance) + ' ' + trans.ui.wagerUnit : trans.ui.wagerManual }}</span>
              </div>
              <div class="rpw-meta-cell">
                <span class="rpw-meta-cell-lbl">{{ trans.ui.slotCountLabel }}</span>
                <span class="rpw-meta-cell-val">{{ activity.total_slots }}</span>
              </div>
              <div class="rpw-meta-cell rpw-meta-cell--wide">
                <clock-circle-outlined style="color:#52c41a;font-size:11px;flex-shrink:0;margin-right:3px" />
                <span class="rpw-meta-cell-lbl">{{ trans.ui.timeStart }}&nbsp;</span>
                <span class="rpw-meta-cell-time">{{ activity.start_at ? activity.start_at.slice(0,16) : trans.ui.timeImmediately }}</span>
              </div>
              <div class="rpw-meta-cell rpw-meta-cell--wide">
                <clock-circle-outlined style="color:#ff4d4f;font-size:11px;flex-shrink:0;margin-right:3px" />
                <span class="rpw-meta-cell-lbl">{{ trans.ui.timeEnd }}&nbsp;</span>
                <span class="rpw-meta-cell-time">{{ activity.end_at ? activity.end_at.slice(0,16) : trans.ui.timePermanent }}</span>
              </div>
            </div>

            <!-- 範圍摘要列（可展開） -->
            <div class="rpw-prize-row" style="margin-top:4px">
              <span class="rpw-prize-row-info" style="font-size:12px;color:#595959;gap:12px">
                <span>
                  <home-outlined style="margin-right:3px;color:#8c8c8c" />
                  <span style="color:#8c8c8c">{{ trans.ui.scopeDeptLabel }}：</span>
                  <span>
                    <template v-if="!activity.scope_departments || !activity.scope_departments.length">{{ trans.ui.scopeNotSelected }}</template>
                    <template v-else>{{ sprintf(trans.ui.scopeDeptCount, activity.scope_departments.length) }}</template>
                  </span>
                </span>
                <span>
                  <control-outlined style="margin-right:3px;color:#8c8c8c" />
                  <span style="color:#8c8c8c">{{ trans.ui.scopeSourceLabel }}：</span>
                  <span>
                    <template v-if="(!activity.scope_machine_cats || !activity.scope_machine_cats.length) && (!activity.scope_platforms || !activity.scope_platforms.length)">{{ trans.ui.scopeNotSelected }}</template>
                    <template v-else>{{ sprintf(trans.ui.scopeSourceCount, (activity.scope_machine_cats || []).length + (activity.scope_platforms || []).length) }}</template>
                  </span>
                </span>
              </span>
              <a-button
                v-if="(activity.scope_departments && activity.scope_departments.length) || (activity.scope_machine_cats && activity.scope_machine_cats.length) || (activity.scope_platforms && activity.scope_platforms.length)"
                size="small" type="link" style="padding:0;font-size:12px"
                @click.stop="expandedScopeCardId = expandedScopeCardId === activity.id ? null : activity.id"
              >
                {{ expandedScopeCardId === activity.id ? trans.ui.scopeCollapseBtn : trans.ui.scopeExpandBtn }}
              </a-button>
            </div>

            <!-- 展開：範圍詳情 -->
            <div v-if="expandedScopeCardId === activity.id" class="rpw-scope-panel">
              <div v-if="activity.scope_departments && activity.scope_departments.length" class="rpw-scope-panel-row">
                <span class="rpw-scope-panel-lbl"><home-outlined /> {{ trans.ui.scopeDeptLabel }}</span>
                <div class="rpw-scope-panel-tags">
                  <a-tag v-for="d in activity.scope_departments" :key="d.id" color="blue" style="margin:2px">{{ d.name }}</a-tag>
                </div>
              </div>
              <div v-if="(activity.scope_machine_cats && activity.scope_machine_cats.length) || (activity.scope_platforms && activity.scope_platforms.length)" class="rpw-scope-panel-row">
                <span class="rpw-scope-panel-lbl"><control-outlined /> {{ trans.ui.scopeSourceLabel }}</span>
                <div class="rpw-scope-panel-tags">
                  <a-tag v-for="s in (activity.scope_machine_cats || [])" :key="'mc'+s.id" color="purple" style="margin:2px">{{ s.name }}</a-tag>
                  <a-tag v-for="s in (activity.scope_platforms || [])"    :key="'gp'+s.id" color="cyan"   style="margin:2px">{{ s.name }}</a-tag>
                </div>
              </div>
            </div>

            <!-- 獎品配置列 -->
            <div class="rpw-prize-row">
              <span class="rpw-prize-row-info">
                <gift-outlined style="color:#fa8c16;margin-right:5px" />
                <span style="color:#595959;font-size:13px">{{ trans.ui.prizeLabel }}</span>
                <span :class="['rpw-prize-qty-pill', getPrizeTotalQty(activity.id) === activity.total_slots ? 'rpw-prize-qty-pill--ok' : 'rpw-prize-qty-pill--warn']">
                  {{ getPrizeTotalQty(activity.id) }} / {{ activity.total_slots }}
                </span>
              </span>
              <a-button size="small" type="link" style="padding:0;font-size:12px" @click.stop="togglePrizeCard(activity)">
                {{ expandedCardId === activity.id ? trans.ui.collapseBtn : trans.ui.expandBtn }}
              </a-button>
            </div>

            <!-- 展開：獎品列表 -->
            <div v-if="expandedCardId === activity.id" class="rpw-prize-panel">
              <a-spin :spinning="!!prizeLoading[activity.id]">
                <div class="rpw-prize-panel-head">
                  <span>
                    <a-tag v-if="getPrizeTotalQty(activity.id) === activity.total_slots" color="success">
                      <check-outlined /> {{ trans.ui.qtyMatch }}
                    </a-tag>
                    <a-tag v-else color="warning">
                      {{ sprintf(trans.ui.prizeShortfall, activity.total_slots - getPrizeTotalQty(activity.id)) }}
                    </a-tag>
                  </span>
                  <a-button
                    v-if="!activity.generated_at"
                    size="small"
                    type="primary"
                    ghost
                    @click.stop="showPrizeModal(activity)"
                  >
                    <plus-outlined /> {{ trans.ui.addBtn }}
                  </a-button>
                </div>
                <div
                  v-for="cfg in (prizeConfigs[activity.id] || [])"
                  :key="cfg.id"
                  class="rpw-prize-item"
                >
                  <span class="rpw-prize-lft">
                    <img v-if="cfg.prize_image" :src="cfg.prize_image" class="rpw-prize-thumb" />
                    <a-tag :color="prizeTypeColor(cfg.prize_type)" style="margin-right:4px;font-size:11px">
                      {{ prizeTypeText(cfg.prize_type) }}
                    </a-tag>
                    <span class="rpw-prize-nm">
                      {{ cfg.prize_name || prizeTypeText(cfg.prize_type) }}
                      <span v-if="cfg.prize_value > 0" class="rpw-prize-vl">{{ cfg.prize_value }}</span>
                    </span>
                  </span>
                  <span class="rpw-prize-rgt">
                    <span class="rpw-prize-qt">×{{ cfg.quantity }}</span>
                    <a-space v-if="!activity.generated_at" size="small" style="margin-left:4px">
                      <a-button size="small" type="text" @click.stop="showPrizeModal(activity, cfg)">
                        <edit-outlined />
                      </a-button>
                      <a-popconfirm :title="trans.confirmDeletePrize" @confirm="doDeletePrizeConfig(cfg, activity)">
                        <a-button size="small" type="text" danger><delete-outlined /></a-button>
                      </a-popconfirm>
                    </a-space>
                    <a-tag v-else color="default" style="margin-left:4px;font-size:11px">
                      <lock-outlined />
                    </a-tag>
                  </span>
                </div>
                <div v-if="!(prizeConfigs[activity.id] || []).length" class="rpw-prize-empty">
                  {{ trans.ui.noPrizeConfig }}
                </div>
              </a-spin>
            </div>

            <!-- 已生成提示條 -->
            <div v-if="activity.generated_at" class="rpw-gen-badge">
              <check-circle-outlined style="margin-right:6px" />
              {{ trans.ui.generatedBadge }}
              <span class="rpw-gen-time">{{ activity.generated_at.slice(0, 16) }}</span>
            </div>

            <!-- 操作區 -->
            <div class="rpw-action-bar">
              <a-tooltip :title="activity.generated_at ? trans.ui.tooltipAlreadyGen : ''">
                <a-button
                  size="small"
                  :disabled="!!activity.generated_at"
                  @click.stop="showPrizeModal(activity)"
                >
                  <gift-outlined /> {{ trans.addPrize }}
                </a-button>
              </a-tooltip>
              <a-tooltip :title="generateTooltip(activity)">
                <a-popconfirm
                  :title="trans.confirmGenerate"
                  :disabled="generateDisabled(activity)"
                  @confirm="doGenerate(activity)"
                >
                  <a-button
                    type="primary"
                    size="small"
                    :disabled="generateDisabled(activity)"
                  >
                    <thunderbolt-outlined /> {{ trans.generate }}
                  </a-button>
                </a-popconfirm>
              </a-tooltip>
              <a-popconfirm
                v-if="activity.status === 'active'"
                :title="trans.confirmEnd"
                @confirm="doEndActivity(activity)"
              >
                <a-button danger size="small"><stop-outlined /> {{ trans.end }}</a-button>
              </a-popconfirm>
              <a-popconfirm
                v-if="activity.status !== 'active'"
                :title="trans.confirmDelete"
                @confirm="doDeleteActivity(activity)"
              >
                <a-button danger size="small"><delete-outlined /> {{ trans.delete }}</a-button>
              </a-popconfirm>
            </div>

          </div>
        </a-card>
      </a-col>
    </a-row>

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
        <!-- 宣傳圖 -->
        <a-form-item :label="trans.ui.bannerLabel">
          <a-upload
            :before-upload="beforeBannerUpload"
            :custom-request="handleBannerUpload"
            :show-upload-list="false"
            accept="image/jpeg,image/png,image/jpg"
          >
            <a-button type="dashed" block>
              <upload-outlined /> {{ trans.ui.bannerBtn }}
            </a-button>
          </a-upload>
          <div class="field-hint">{{ trans.ui.bannerHint }}</div>
          <a-spin :spinning="bannerUploading" style="display:block;margin-top:10px">
            <div v-if="activityForm.banner_url" class="rpw-preview-wrap">
              <img :src="activityForm.banner_url" class="rpw-preview-img" />
              <a-button
                type="text"
                danger
                size="small"
                class="rpw-preview-del"
                @click="activityForm.banner_url = ''"
              ><delete-outlined /></a-button>
            </div>
          </a-spin>
        </a-form-item>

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
            <a-form-item :label="trans.fieldWagerPerChance" required>
              <a-input-number
                v-model:value="activityForm.wager_per_chance"
                :min="0"
                :precision="2"
                style="width:100%"
                :disabled="!!editingActivity && !!editingActivity.generated_at"
                addon-after="元/次"
              />
              <div class="field-hint">{{ trans.ui.wagerZeroHint }}</div>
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
                addon-after="格"
              />
            </a-form-item>
          </a-col>
        </a-row>

        <!-- 未使用次數上限 -->
        <a-form-item :label="trans.fieldMaxPendingChances">
          <a-input-number
            v-model:value="activityForm.max_pending_chances"
            :min="0"
            :precision="0"
            style="width:100%"
            :addon-after="activityForm.max_pending_chances === 0 ? trans.ui.pendingUnlimited : trans.ui.countUnit"
          />
          <div class="field-hint">{{ trans.phMaxPendingChances }}</div>
        </a-form-item>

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
                :placeholder="trans.ui.startPlaceholder"
              />
              <div class="field-hint">{{ trans.ui.wagerTimeStartHint }}</div>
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
                :placeholder="trans.ui.endPlaceholder"
              />
              <div class="field-hint">{{ trans.ui.wagerTimeEndHint }}</div>
            </a-form-item>
          </a-col>
        </a-row>

        <!-- 玩法說明 -->
        <a-form-item :label="trans.ui.descLabel">
          <div class="desc-toolbar">
            <span class="desc-hint">{{ trans.ui.descHint }}</span>
            <a-button size="small" type="dashed" @click="fillDefaultDescription">
              <file-text-outlined /> {{ trans.ui.descDefaultBtn }}
            </a-button>
          </div>
          <a-textarea
            v-model:value="activityForm.description"
            :rows="12"
            :placeholder="trans.ui.descPlaceholder"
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
      width="520px"
      destroyOnClose
    >
      <a-form :model="prizeForm" layout="vertical">
        <!-- 類型 -->
        <a-form-item :label="trans.ui.prizeTypeLabel" required>
          <a-select v-model:value="prizeForm.prize_type" style="width:100%">
            <a-select-option value="balance">{{ trans.prizeTypeBalance }}</a-select-option>
            <a-select-option value="points">{{ trans.prizeTypePoints }}</a-select-option>
            <a-select-option value="lottery_ticket">{{ trans.prizeTypeLottery }}</a-select-option>
            <a-select-option value="physical">{{ trans.prizeTypePhysical }}</a-select-option>
            <a-select-option value="empty">{{ trans.prizeTypeEmpty }}</a-select-option>
          </a-select>
        </a-form-item>

        <!-- 摸獎券提示 -->
        <a-alert
          v-if="prizeForm.prize_type === 'lottery_ticket'"
          type="warning"
          show-icon
          style="margin-bottom:16px"
          :message="trans.ui.lotteryTicketHint"
        />

        <!-- 數值 & 數量（並排） -->
        <a-row :gutter="16">
          <a-col :span="12">
            <a-form-item v-if="prizeForm.prize_type !== 'empty'" :label="trans.ui.prizeValueLabel" required>
              <a-input-number
                v-model:value="prizeForm.prize_value"
                :min="1"
                :precision="0"
                style="width:100%"
                :addon-after="prizeValueUnit"
              />
            </a-form-item>
          </a-col>
          <a-col :span="12">
            <a-form-item :label="trans.ui.prizeQtyLabel" required>
              <a-input-number v-model:value="prizeForm.quantity" :min="1" style="width:100%" addon-after="個" />
            </a-form-item>
          </a-col>
        </a-row>

        <!-- 名稱 & 排序（並排） -->
        <a-row :gutter="16">
          <a-col :span="16">
            <a-form-item :label="trans.ui.prizeNameLabel">
              <a-input v-model:value="prizeForm.prize_name" :placeholder="trans.phPrizeName" />
            </a-form-item>
          </a-col>
          <a-col :span="8">
            <a-form-item :label="trans.ui.prizeSortLabel">
              <a-input-number v-model:value="prizeForm.sort" :min="0" style="width:100%" />
            </a-form-item>
          </a-col>
        </a-row>

        <!-- 實物禮品圖片 -->
        <a-form-item v-if="prizeForm.prize_type === 'physical'" :label="trans.ui.prizeImageLabel">
          <a-upload
            :before-upload="beforePrizeImageUpload"
            :custom-request="handlePrizeImageUpload"
            :show-upload-list="false"
            accept="image/jpeg,image/png,image/jpg"
          >
            <a-button type="dashed" block>
              <upload-outlined /> {{ trans.ui.prizeImageBtn }}
            </a-button>
          </a-upload>
          <div class="field-hint">{{ trans.ui.prizeImageHint }}</div>
          <a-spin :spinning="prizeUploading" style="display:block;margin-top:8px">
            <div v-if="prizeForm.prize_image" class="rpw-preview-wrap">
              <img :src="prizeForm.prize_image" class="rpw-prize-preview-img" />
              <a-button
                type="text"
                danger
                size="small"
                class="rpw-preview-del"
                @click="prizeForm.prize_image = ''"
              ><delete-outlined /></a-button>
            </div>
          </a-spin>
        </a-form-item>
      </a-form>
    </a-modal>

    <!-- ── 打碼來源範圍 Modal ─────────────────────────────────────────────────── -->
    <a-modal
      v-model:visible="scopeModalVisible"
      :title="trans.ui.scopeTitle"
      :confirmLoading="scopeSaving"
      @ok="submitScopes"
      @cancel="scopeModalVisible = false"
      width="720px"
      destroyOnClose
    >
      <a-alert
        :message="trans.ui.scopeAlert"
        type="info"
        show-icon
        style="margin-bottom:16px"
      />

      <!-- 門店 -->
      <div class="scope-title" style="margin-bottom:8px">
        <home-outlined style="margin-right:6px" /> {{ trans.ui.scopeDeptTitle }}<span style="color:#ff4d4f;margin-left:2px">*</span>
        <span class="scope-hint">（{{ trans.ui.scopeDeptHint }}）</span>
      </div>
      <a-alert
        v-if="conflictedDepartmentIds.length"
        :message="trans.ui.scopeDeptConflictAlert"
        type="warning"
        show-icon
        style="margin-bottom:8px"
      />
      <div v-if="departmentsOptions.length" class="scope-check-wrap">
        <a-checkbox-group v-model:value="scopeDepartmentIds" style="display:flex;flex-wrap:wrap;gap:4px 16px">
          <template v-for="d in departmentsOptions" :key="d.id">
            <a-tooltip v-if="conflictedDepartmentIds.includes(d.id)" :title="trans.ui.scopeDeptConflictTip">
              <a-checkbox :value="d.id" disabled>{{ d.name }}</a-checkbox>
            </a-tooltip>
            <a-checkbox v-else :value="d.id">{{ d.name }}</a-checkbox>
          </template>
        </a-checkbox-group>
      </div>
      <a-empty v-else :description="trans.ui.scopeNoDept" :image-size="40" style="margin-bottom:8px" />

      <a-divider style="margin:14px 0" />

      <!-- 打碼來源 -->
      <div class="scope-title" style="margin-bottom:12px">
        <control-outlined style="margin-right:6px" /> {{ trans.ui.scopeSourceTitle }}<span style="color:#ff4d4f;margin-left:2px">*</span>
        <span class="scope-hint">（{{ trans.ui.scopeSourceHint }}）</span>
      </div>
      <a-row :gutter="16">
        <!-- 實體機台：鋼珠 + 斯洛 共用同一個 checkbox-group，避免互相覆蓋 -->
        <a-col :span="16">
          <div class="scope-sub-title"><shop-outlined /> {{ trans.ui.scopeMachineTitle }}</div>
          <div class="scope-check-wrap">
            <a-checkbox-group v-model:value="scopeMachineIds" style="width:100%">
              <a-row :gutter="8">
                <a-col :span="12">
                  <div class="scope-machine-type-label">{{ trans.ui.scopeSteelBall }}</div>
                  <template v-if="steelBallCategories.length">
                    <div v-for="cat in steelBallCategories" :key="cat.id" class="scope-chk-row">
                      <a-checkbox :value="cat.id">{{ cat.name }}</a-checkbox>
                    </div>
                  </template>
                  <span v-else style="color:#bfbfbf;font-size:12px">{{ trans.ui.scopeNoSteelBall }}</span>
                </a-col>
                <a-col :span="12">
                  <div class="scope-machine-type-label">{{ trans.ui.scopeSlotMachine }}</div>
                  <template v-if="slotCategories.length">
                    <div v-for="cat in slotCategories" :key="cat.id" class="scope-chk-row">
                      <a-checkbox :value="cat.id">{{ cat.name }}</a-checkbox>
                    </div>
                  </template>
                  <span v-else style="color:#bfbfbf;font-size:12px">{{ trans.ui.scopeNoSlot }}</span>
                </a-col>
              </a-row>
            </a-checkbox-group>
          </div>
        </a-col>
        <!-- 電子遊戲平台 -->
        <a-col :span="8">
          <div class="scope-sub-title"><desktop-outlined /> {{ trans.ui.scopePlatformTitle }}</div>
          <div v-if="gamePlatformsOptions.length" class="scope-check-wrap">
            <a-checkbox-group v-model:value="scopePlatformIds" style="width:100%">
              <div v-for="p in gamePlatformsOptions" :key="p.id" class="scope-chk-row">
                <a-checkbox :value="p.id">{{ p.name }}</a-checkbox>
              </div>
            </a-checkbox-group>
          </div>
          <a-empty v-else :description="trans.ui.scopeNoPlatform" :image-size="40" />
        </a-col>
      </a-row>
    </a-modal>

    <!-- ── 補發機會 Modal ────────────────────────────────────────────────────── -->
    <a-modal
      v-model:visible="issueChanceModalVisible"
      :title="trans.ui.issueChanceTitle"
      :confirmLoading="issueChanceSaving"
      @ok="submitIssueChance"
      @cancel="issueChanceModalVisible = false"
      width="420px"
      destroyOnClose
    >
      <a-form :model="issueChanceForm" :label-col="{span:8}" :wrapper-col="{span:14}">
        <a-form-item :label="trans.ui.issueUuidLabel" required>
          <a-input v-model:value="issueChanceForm.player_uuid" :placeholder="trans.phPlayerUuid" />
        </a-form-item>
        <a-form-item :label="trans.ui.issueCountLabel" required>
          <a-input-number
            v-model:value="issueChanceForm.count"
            :min="1"
            :max="100"
            style="width:100%"
            :addon-after="trans.ui.countUnit"
          />
        </a-form-item>
      </a-form>
    </a-modal>
    <!-- ── 替換獎項 Modal ─────────────────────────────────────────────────────── -->
    <a-modal
      v-model:visible="injectPrizeModalVisible"
      :title="trans.injectPrize"
      :confirmLoading="injectPrizeSaving"
      @ok="submitInjectPrize"
      @cancel="injectPrizeModalVisible = false"
      width="520px"
      destroyOnClose
    >
      <a-form :model="injectPrizeForm" layout="vertical">
        <!-- 類型 -->
        <a-form-item :label="trans.ui.prizeTypeLabel" required>
          <a-select v-model:value="injectPrizeForm.prize_type" style="width:100%">
            <a-select-option value="balance">{{ trans.prizeTypeBalance }}</a-select-option>
            <a-select-option value="points">{{ trans.prizeTypePoints }}</a-select-option>
            <a-select-option value="lottery_ticket">{{ trans.prizeTypeLottery }}</a-select-option>
            <a-select-option value="physical">{{ trans.prizeTypePhysical }}</a-select-option>
            <a-select-option value="empty">{{ trans.prizeTypeEmpty }}</a-select-option>
          </a-select>
        </a-form-item>

        <!-- 摸獎券提示 -->
        <a-alert
          v-if="injectPrizeForm.prize_type === 'lottery_ticket'"
          type="warning"
          show-icon
          style="margin-bottom:16px"
          :message="trans.ui.lotteryTicketHint"
        />

        <!-- 數值 & 數量（並排） -->
        <a-row :gutter="16">
          <a-col v-if="!['physical','empty'].includes(injectPrizeForm.prize_type)" :span="12">
            <a-form-item :label="trans.ui.prizeValueLabel" required>
              <a-input-number
                v-model:value="injectPrizeForm.prize_value"
                :min="1"
                :precision="0"
                style="width:100%"
              />
            </a-form-item>
          </a-col>
          <a-col :span="['physical','empty'].includes(injectPrizeForm.prize_type) ? 24 : 12">
            <a-form-item :label="trans.ui.prizeQtyLabel" required>
              <a-input-number v-model:value="injectPrizeForm.quantity" :min="1" :max="1000" style="width:100%" addon-after="格" />
            </a-form-item>
          </a-col>
        </a-row>

        <!-- 名稱 -->
        <a-form-item :label="trans.ui.prizeNameLabel">
          <a-input v-model:value="injectPrizeForm.prize_name" :placeholder="trans.phPrizeName" />
        </a-form-item>

        <!-- 可替換的獎項類型 -->
        <a-form-item :label="trans.ui.injectTargetTypesLabel" required>
          <a-spin :spinning="injectPrizeTypesLoading">
            <template v-if="!injectPrizeTypesLoading">
              <a-alert
                v-if="availablePrizeTypes.every(t => t.available_count === 0)"
                type="warning"
                show-icon
                :message="trans.ui.injectNoAvailableTypes"
                style="margin-bottom:4px"
              />
              <a-checkbox-group
                v-else
                v-model:value="injectPrizeForm.target_prize_types"
                style="display:flex;flex-direction:column;gap:6px"
              >
                <a-checkbox
                  v-for="t in availablePrizeTypes"
                  :key="t.prize_type"
                  :value="t.prize_type"
                  :disabled="t.available_count === 0"
                >
                  {{ prizeTypeLabel(t.prize_type) }}
                  <a-tag
                    :color="t.available_count > 0 ? 'blue' : 'default'"
                    style="margin-left:4px;font-size:11px"
                  >{{ t.available_count }} / {{ t.total_count }} 格</a-tag>
                </a-checkbox>
              </a-checkbox-group>
            </template>
          </a-spin>
          <div class="field-hint">{{ trans.ui.injectTargetTypesHint }}</div>
        </a-form-item>

        <!-- 實物禮品圖片 -->
        <a-form-item v-if="injectPrizeForm.prize_type === 'physical'" :label="trans.ui.prizeImageLabel">
          <a-upload
            :before-upload="beforePrizeImageUpload"
            :custom-request="handleInjectPrizeImageUpload"
            :show-upload-list="false"
            accept="image/jpeg,image/png,image/jpg"
          >
            <a-button type="dashed" block>
              <upload-outlined /> {{ trans.ui.prizeImageBtn }}
            </a-button>
          </a-upload>
          <div class="field-hint">{{ trans.ui.prizeImageHint }}</div>
          <a-spin :spinning="injectPrizeUploading" style="display:block;margin-top:8px">
            <div v-if="injectPrizeForm.prize_image" class="rpw-preview-wrap">
              <img :src="injectPrizeForm.prize_image" class="rpw-prize-preview-img" />
              <a-button
                type="text"
                danger
                size="small"
                class="rpw-preview-del"
                @click="injectPrizeForm.prize_image = ''"
              ><delete-outlined /></a-button>
            </div>
          </a-spin>
        </a-form-item>
      </a-form>
    </a-modal>

    <!-- ── 中獎記錄 Drawer ──────────────────────────────────────────────────── -->
    <a-drawer
      v-model:visible="recordDrawerVisible"
      :title="trans.tabRecords + ' — ' + (recordActivity ? recordActivity.name : '')"
      width="900"
      placement="right"
      destroyOnClose
      @close="recordDrawerVisible = false"
    >
      <!-- 篩選列 -->
      <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:16px">
        <a-input
          v-model:value="recordFilter.player_uuid"
          :placeholder="trans.recordPlayerUuid"
          style="width:200px"
          allow-clear
          @pressEnter="() => { recordPage = 1; loadRecords(); }"
        />
        <a-select
          v-model:value="recordFilter.prize_type"
          :placeholder="trans.recordPrizeType"
          style="width:130px"
          allow-clear
          @change="() => { recordPage = 1; loadRecords(); }"
        >
          <a-select-option value="balance">{{ trans.prizeTypeBalance }}</a-select-option>
          <a-select-option value="points">{{ trans.prizeTypePoints }}</a-select-option>
          <a-select-option value="lottery_ticket">{{ trans.prizeTypeLottery }}</a-select-option>
          <a-select-option value="physical">{{ trans.prizeTypePhysical }}</a-select-option>
          <a-select-option value="empty">{{ trans.prizeTypeEmpty }}</a-select-option>
        </a-select>
        <a-button type="primary" @click="() => { recordPage = 1; loadRecords(); }">{{ trans.ui.recordSearchBtn }}</a-button>
        <a-button @click="resetRecordFilter">{{ trans.ui.recordResetBtn }}</a-button>
        <span style="color:#8c8c8c;font-size:13px;margin-left:4px">{{ sprintf(trans.ui.recordTotalFmt || '%d', recordTotal) }}</span>
      </div>

      <a-table
        :loading="recordLoading"
        :data-source="recordList"
        :columns="recordColumns"
        :pagination="{
          current: recordPage,
          pageSize: recordPageSize,
          total: recordTotal,
          showSizeChanger: false,
          size: 'small',
        }"
        @change="onRecordTableChange"
        row-key="id"
        size="small"
        :scroll="{ x: 800 }"
      >
        <template #bodyCell="{ column, record }">
          <template v-if="column.key === 'prize_type'">
            <a-tag :color="prizeTypeColor(record.prize_type)">{{ prizeTypeText(record.prize_type) }}</a-tag>
          </template>
          <template v-else-if="column.key === 'prize_value'">
            {{ record.prize_value > 0 ? record.prize_value : '-' }}
          </template>
          <template v-else-if="column.key === 'action'">
            <span v-if="record.prize_type !== 'physical'">-</span>
            <a-tag v-else-if="record.physical_delivered" color="success">{{ trans.ui.recordDelivered }}</a-tag>
            <a-popconfirm
              v-else
              :title="trans.confirmMarkDelivered"
              @confirm="doMarkDelivered(record)"
            >
              <a-button type="link" size="small" :loading="!!markDelivering[record.id]">
                {{ trans.ui.recordMarkBtn }}
              </a-button>
            </a-popconfirm>
          </template>
        </template>
      </a-table>
    </a-drawer>

    <!-- ── 紅包牆格子視圖 Drawer ────────────────────────────────────────────── -->
    <a-drawer
      v-model:visible="wallDrawerVisible"
      :title="wallActivity ? (wallActivity.name + ' — ' + trans.ui.wallDrawerTitle) : trans.ui.wallDrawerTitle"
      placement="right"
      width="640"
      destroyOnClose
      @close="wallDrawerVisible = false"
    >
      <a-spin :spinning="wallLoading">
        <template v-if="!wallLoading && !wallSlots.length">
          <a-empty :description="trans.ui.wallNotGenerated" />
        </template>
        <template v-else>
          <!-- 圖例 -->
          <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px;align-items:center">
            <span v-for="t in wallLegend" :key="t.type" style="display:flex;align-items:center;gap:4px;font-size:12px">
              <span :style="{width:'14px',height:'14px',borderRadius:'3px',background:t.color,display:'inline-block'}"></span>
              {{ t.label }}
            </span>
            <span style="display:flex;align-items:center;gap:4px;font-size:12px">
              <span style="width:14px;height:14px;border-radius:3px;background:#bfbfbf;display:inline-block;opacity:0.5"></span>
              {{ trans.ui.wallSlotClaimed }}
            </span>
          </div>

          <!-- 格子 Grid (5 列) -->
          <div
            style="display:grid;grid-template-columns:repeat(5,1fr);gap:6px"
          >
            <a-tooltip
              v-for="slot in wallPageSlots"
              :key="slot.slot_index"
              :title="wallCellTooltip(slot)"
              placement="top"
            >
              <div :class="['rpw-wall-cell', slot.status === 'claimed' ? 'rpw-wall-cell--claimed' : '']"
                   :style="wallCellStyle(slot)">
                <span class="rpw-wall-cell-num">{{ slot.slot_index }}</span>
                <span v-if="slot.status === 'claimed'" class="rpw-wall-cell-icon">✓</span>
              </div>
            </a-tooltip>
          </div>

          <!-- 分頁 -->
          <div style="display:flex;justify-content:space-between;align-items:center;margin-top:16px">
            <a-button size="small" :disabled="wallPage <= 1" @click="wallPage--">
              ‹ {{ trans.ui.wallPrev }}
            </a-button>
            <span style="font-size:12px;color:#595959">
              {{ sprintf(trans.ui.wallPageInfo, wallPage, wallTotalPages) }}
            </span>
            <a-button size="small" :disabled="wallPage >= wallTotalPages" @click="wallPage++">
              {{ trans.ui.wallNext }} ›
            </a-button>
          </div>
        </template>
      </a-spin>
    </a-drawer>

    <!-- ── 玩家次數 Drawer ────────────────────────────────────────────────────── -->
    <a-drawer
      v-model:visible="chancesDrawerVisible"
      :title="chancesActivity ? (chancesActivity.name + ' — ' + trans.ui.chancesDrawerTitle) : trans.ui.chancesDrawerTitle"
      placement="right"
      width="680"
      destroyOnClose
      @close="chancesDrawerVisible = false"
    >
      <!-- 搜尋列 -->
      <div style="display:flex;gap:8px;align-items:center;margin-bottom:14px">
        <a-input-search
          v-model:value="chancesSearchText"
          :placeholder="trans.ui.chancesSearchPh"
          style="flex:1"
          allow-clear
        />
        <a-button :loading="chancesLoading" @click="loadPlayerChances">
          <reload-outlined /> {{ trans.ui.chancesRefresh }}
        </a-button>
      </div>

      <!-- 彙總統計 -->
      <div v-if="!chancesLoading && chancesList.length" class="rpw-chances-summary">
        <div class="rpw-chances-stat">
          <div class="rpw-chances-stat-val">{{ chancesSummary.players }}</div>
          <div class="rpw-chances-stat-lbl">{{ trans.ui.chancesStatPlayers }}</div>
        </div>
        <div class="rpw-chances-stat">
          <div class="rpw-chances-stat-val">{{ chancesSummary.total }}</div>
          <div class="rpw-chances-stat-lbl">{{ trans.ui.chancesColTotal }}</div>
        </div>
        <div class="rpw-chances-stat">
          <div class="rpw-chances-stat-val">{{ chancesSummary.used }}</div>
          <div class="rpw-chances-stat-lbl">{{ trans.ui.chancesColUsed }}</div>
        </div>
        <div class="rpw-chances-stat">
          <div class="rpw-chances-stat-val-pending">{{ chancesSummary.pending }}</div>
          <div class="rpw-chances-stat-lbl">{{ trans.ui.chancesColPending }}</div>
        </div>
      </div>

      <a-spin :spinning="chancesLoading">
        <a-table
          :data-source="filteredChancesList"
          :columns="chancesColumns"
          :pagination="{ pageSize: 20, showSizeChanger: false, size: 'small' }"
          row-key="player_id"
          size="small"
          :locale="{ emptyText: trans.ui.chancesNoData }"
        >
          <template #bodyCell="{ column, record }">
            <template v-if="column.key === 'player'">
              <div style="font-size:12px">
                <div style="font-family:monospace;letter-spacing:0.3px">{{ record.player_uuid }}</div>
                <div v-if="record.player_name" style="color:#8c8c8c;margin-top:1px">{{ record.player_name }}</div>
              </div>
            </template>
            <template v-else-if="column.key === 'total'">
              <span style="font-weight:600;color:#262626">{{ record.total }}</span>
            </template>
            <template v-else-if="column.key === 'used'">
              <span style="color:#595959">{{ record.used }}</span>
            </template>
            <template v-else-if="column.key === 'pending'">
              <a-tag :color="record.pending > 0 ? 'orange' : 'default'" style="font-weight:600">{{ record.pending }}</a-tag>
            </template>
          </template>
        </a-table>
      </a-spin>
    </a-drawer>
  </div>
</template>

<script>
export default {
  name: 'RedPacketWall',

  props: {
    department_id:     { type: [Number, String], default: 0 },
    machine_categories:{ type: Array, default: () => [] },
    game_platforms:    { type: Array, default: () => [] },
    departments:       { type: Array, default: () => [] },
    trans:             { type: Object, default: () => ({}) },
  },

  data() {
    return {
      // 活動列表
      activities:     [],
      activityLoading:false,
      filterStatus:   'all',
      expandedCardId: null,

      // 獎品配置（按 activity_id 存）
      prizeConfigs:   {},
      prizeLoading:   {},

      // 活動 Drawer
      activityModalVisible: false,
      activitySaving:       false,
      editingActivity:      null,
      bannerUploading:      false,
      activityForm: {
        name:                '',
        description:         '',
        banner_url:          '',
        wager_per_chance:    100,
        max_pending_chances: 5,
        total_slots:         1000,
        start_at:            null,
        end_at:              null,
      },

      // 獎品 Modal
      prizeModalVisible: false,
      prizeSaving:       false,
      prizeUploading:    false,
      editingPrize:      null,
      currentActivity:   null,
      prizeForm: {
        prize_type:  'balance',
        prize_value: 0,
        prize_name:  '',
        prize_image: '',
        quantity:    1,
        sort:        0,
      },

      // 打碼範圍 Modal
      scopeModalVisible:    false,
      scopeSaving:          false,
      expandedScopeCardId:    null,
      scopeActivityId:        null,
      scopeDepartmentIds:     [],
      scopeMachineIds:        [],
      scopePlatformIds:       [],
      conflictedDepartmentIds: [],

      // 補發機會 Modal
      issueChanceModalVisible: false,
      issueChanceSaving:       false,
      issueChanceActivityId:   null,
      issueChanceForm: { player_uuid: '', count: 1 },

      injectPrizeModalVisible:  false,
      injectPrizeSaving:        false,
      injectPrizeUploading:     false,
      injectPrizeActivityId:    null,
      injectPrizeTypesLoading:  false,
      availablePrizeTypes:      [],
      injectPrizeForm: { prize_type: 'balance', prize_value: 0, prize_name: '', prize_image: '', quantity: 1, target_prize_types: [] },

      // 紅包牆格子視圖 Drawer
      wallDrawerVisible: false,
      wallActivity:      null,
      wallLoading:       false,
      wallSlots:         [],
      wallPage:          1,
      wallPageSize:      30,

      // 玩家次數 Drawer
      chancesDrawerVisible: false,
      chancesActivity:      null,
      chancesLoading:       false,
      chancesList:          [],
      chancesSearchText:    '',

      // 中獎記錄 Drawer
      recordDrawerVisible: false,
      recordActivity:      null,
      recordLoading:       false,
      recordList:          [],
      recordTotal:         0,
      recordPage:          1,
      recordPageSize:      20,
      recordFilter:   { player_uuid: '', prize_type: '' },
      markDelivering: {},
    };
  },

  computed: {
    machineCategoriesOptions() { return this.machine_categories || []; },
    steelBallCategories()      { return this.machineCategoriesOptions.filter(c => c.game_type === 2); },
    slotCategories()           { return this.machineCategoriesOptions.filter(c => c.game_type === 1); },
    gamePlatformsOptions()     { return this.game_platforms    || []; },
    departmentsOptions()       { return this.departments       || []; },
    prizeValueUnit() {
      return {
        balance:        this.trans.ui.unitBalance,
        points:         this.trans.ui.unitPoints,
        lottery_ticket: this.trans.ui.unitTicket,
      }[this.prizeForm.prize_type] || '';
    },
    recordColumns() {
      return [
        { title: this.trans.recordPlayerUuid, dataIndex: 'player_uuid', key: 'player_uuid', width: 160, ellipsis: true },
        { title: this.trans.recordPlayerName, dataIndex: 'player_name',  key: 'player_name',  width: 110 },
        { title: this.trans.recordPrizeType,  dataIndex: 'prize_type',   key: 'prize_type',   width: 110, align: 'center' },
        { title: this.trans.recordPrizeValue, dataIndex: 'prize_value',  key: 'prize_value',  width: 90,  align: 'right' },
        { title: this.trans.recordPrizeName,  dataIndex: 'prize_name',   key: 'prize_name' },
        { title: this.trans.recordClaimedAt,  dataIndex: 'claimed_at',   key: 'claimed_at',   width: 160 },
        { title: this.trans.ui.colAction,     key: 'action',             width: 100, align: 'center' },
      ];
    },
    prizeColumns() {
      return [
        { title: this.trans.prizeType,     key: 'prize_type',  dataIndex: 'prize_type',  width: 120 },
        { title: this.trans.prizeValue,    dataIndex: 'prize_value', key: 'prize_value', width: 90 },
        { title: this.trans.prizeName,     dataIndex: 'prize_name',  key: 'prize_name' },
        { title: this.trans.prizeQuantity, dataIndex: 'quantity',    key: 'quantity',    width: 80 },
        { title: this.trans.prizeSort,     dataIndex: 'sort',        key: 'sort',        width: 70 },
        { title: this.trans.ui.colAction,  key: 'prize_actions', width: 150 },
      ];
    },
    activeCount() { return this.activities.filter(a => a.status === 'active').length; },
    draftCount()  { return this.activities.filter(a => a.status === 'draft').length; },
    endedCount()  { return this.activities.filter(a => a.status === 'ended').length; },
    wallTotalPages() {
      return Math.max(1, Math.ceil(this.wallSlots.length / this.wallPageSize));
    },
    wallPageSlots() {
      const start = (this.wallPage - 1) * this.wallPageSize;
      return this.wallSlots.slice(start, start + this.wallPageSize);
    },
    wallLegend() {
      return [
        { type: 'balance',        label: this.trans.prizeTypeBalance,  color: '#95de64' },
        { type: 'points',         label: this.trans.prizeTypePoints,   color: '#69c0ff' },
        { type: 'lottery_ticket', label: this.trans.prizeTypeLottery,  color: '#b37feb' },
        { type: 'physical',       label: this.trans.prizeTypePhysical, color: '#ffd591' },
        { type: 'empty',          label: this.trans.prizeTypeEmpty,    color: '#f0f0f0' },
      ];
    },
    chancesColumns() {
      return [
        { title: this.trans.ui.chancesColPlayer,  key: 'player',  dataIndex: 'player_uuid', width: 220 },
        {
          title: this.trans.ui.chancesColTotal,
          key: 'total', dataIndex: 'total', width: 100, align: 'center',
          sorter: (a, b) => a.total - b.total,
        },
        {
          title: this.trans.ui.chancesColUsed,
          key: 'used', dataIndex: 'used', width: 100, align: 'center',
          sorter: (a, b) => a.used - b.used,
        },
        {
          title: this.trans.ui.chancesColPending,
          key: 'pending', dataIndex: 'pending', width: 110, align: 'center',
          sorter: (a, b) => a.pending - b.pending,
          defaultSortOrder: 'descend',
        },
      ];
    },
    filteredChancesList() {
      const q = (this.chancesSearchText || '').trim().toLowerCase();
      if (!q) return this.chancesList;
      return this.chancesList.filter(r =>
        (r.player_uuid || '').toLowerCase().includes(q) ||
        (r.player_name || '').toLowerCase().includes(q)
      );
    },
    chancesSummary() {
      const list = this.chancesList;
      return {
        players: list.length,
        total:   list.reduce((s, r) => s + (r.total || 0), 0),
        used:    list.reduce((s, r) => s + (r.used  || 0), 0),
        pending: list.reduce((s, r) => s + (r.pending || 0), 0),
      };
    },
  },

  watch: {
    'activityForm.wager_per_chance'() {
      this.autoRefreshDescription();
    },
    'activityForm.max_pending_chances'() {
      this.autoRefreshDescription();
    },
    'activityForm.start_at'() {
      this.autoRefreshDescription();
    },
    'activityForm.end_at'() {
      this.autoRefreshDescription();
    },
  },

  mounted() {
    this.loadActivities();
    this._bindExAdminRefresh();
  },

  activated() {
    this.loadActivities();
    this._bindExAdminRefresh();
  },

  beforeUnmount() {
    this._cleanupExAdminRefresh();
  },

  deactivated() {
    this._cleanupExAdminRefresh();
  },

  methods: {
    // ── ExAdmin 頭部刷新按鈕偵測 ────────────────────────────────────────────
    _bindExAdminRefresh() {
      if (this._exAdminRefreshUnwatch) return;
      try {
        const syms = Object.getOwnPropertySymbols(window.$app?._context?.provides || {});
        const stateSym = syms.find(s => s.description === 'state');
        if (!stateSym) return;
        const state = window.$app._context.provides[stateSym];
        let wasLoading = false;
        this._exAdminRefreshUnwatch = this.$watch(
          () => state.loading,
          (newVal) => {
            if (!newVal && wasLoading) this.loadActivities();
            wasLoading = !!newVal;
          }
        );
      } catch (_) {}
    },
    _cleanupExAdminRefresh() {
      if (this._exAdminRefreshUnwatch) {
        this._exAdminRefreshUnwatch();
        this._exAdminRefreshUnwatch = null;
      }
    },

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
          this.$message.error(res.message || this.trans.ui.loadFailed);
        }
      } catch (e) {
        this.$message.error(e.message || this.trans.ui.loadFailed);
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
            banner_url:       record.banner_url || '',
            wager_per_chance:    parseFloat(record.wager_per_chance),
            max_pending_chances: parseInt(record.max_pending_chances) || 0,
            total_slots:         record.total_slots,
            start_at:            record.start_at,
            end_at:              record.end_at,
          }
        : { name: '', description: '', banner_url: '', wager_per_chance: 100, max_pending_chances: 5, total_slots: 1000, start_at: null, end_at: null };
      this.activityModalVisible = true;
    },

    async submitActivity() {
      if (!this.activityForm.name) {
        this.$message.error(this.trans.errNameRequired);
        return;
      }
      if (this.activityForm.wager_per_chance === null || this.activityForm.wager_per_chance === undefined || this.activityForm.wager_per_chance === '') {
        this.$message.error(this.trans.errWagerRequired);
        return;
      }
      if (!this.activityForm.total_slots || this.activityForm.total_slots < 1) {
        this.$message.error(this.trans.errTotalSlotsMin);
        return;
      }
      if (this.activityForm.start_at && this.activityForm.end_at && this.activityForm.end_at <= this.activityForm.start_at) {
        this.$message.error(this.trans.errEndBeforeStart);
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
          this.$message.success(this.trans.ui.saveSuccess);
          this.activityModalVisible = false;
          this.loadActivities();
        } else {
          this.$message.error(res.message || this.trans.ui.opFailed);
        }
      } catch (e) {
        this.$message.error(e.message || this.trans.ui.opFailed);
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
          this.$message.success(this.trans.msgDeleteSuccess);
          if (this.expandedCardId === record.id) this.expandedCardId = null;
          this.loadActivities();
        } else {
          this.$message.error(res.message || this.trans.ui.opFailed);
        }
      } catch (e) {
        this.$message.error(e.message || this.trans.ui.opFailed);
      }
    },

    getActivity(id) {
      return this.activities.find(a => a.id === id) || null;
    },

    sprintf(fmt, ...args) {
      let i = 0;
      return (fmt || '').replace(/%d|%s/g, () => args[i++] ?? '');
    },

    statusText(s)  {
      return { draft: this.trans.statusDraft, active: this.trans.statusActive, ended: this.trans.statusEnded }[s] || s;
    },
    statusColor(s) { return { draft:'default', active:'green', ended:'red' }[s] || 'default'; },

    wagerStatusInfo(activity) {
      if (activity.status !== 'active') return null;
      const now   = new Date();
      const start = activity.start_at ? new Date(activity.start_at) : null;
      const end   = activity.end_at   ? new Date(activity.end_at)   : null;
      if (start && start > now) return { text: this.trans.ui.wagerStatusPending, color: 'orange' };
      if (end   && end   < now) return { text: this.trans.ui.wagerStatusEnded,   color: 'volcano' };
      return { text: this.trans.ui.wagerStatusActive, color: 'blue' };
    },

    getDefaultDescription() {
      const wager   = parseFloat(this.activityForm.wager_per_chance) || 0;
      const maxPend = parseInt(this.activityForm.max_pending_chances) || 0;

      // 打碼起訖時間：表單有填才納入預設說明，兩者皆空則維持原預設文案
      const start = this.activityForm.start_at ? String(this.activityForm.start_at).slice(0, 16) : '';
      const end   = this.activityForm.end_at   ? String(this.activityForm.end_at).slice(0, 16)   : '';
      const timeLine = (start && end) ? `${start} ～ ${end}`
                    : start           ? `${start} 起`
                    : end             ? `至 ${end} 止`
                    : '';
      const timeSection = timeLine
        ? `【活動時間】
${timeLine}

`
        : '';

      const wagerLine = wager > 0
        ? `活動期間，每消費滿 ${wager} 元打碼，即可獲得 1 次抽取紅包的機會，機會累積不清零。`
        : '活動期間，由工作人員依活動規則手動發放抽取紅包的機會。';

      const pendingLine = maxPend > 0
        ? `每位玩家最多可同時持有 ${maxPend} 次未使用機會，超過上限後新獲得的機會將不再累積，請把握機會及時領取！`
        : '未使用機會無上限，可持續累積。';

      return `🧧 紅包牆活動玩法說明

${timeSection}【參與方式】
${wagerLine}

${pendingLine}

【領取流程】
獲得機會後，前往紅包牆點擊任意紅包格即可領取，每格先到先得。機會有效期至活動結束為止。

【獎品種類】
• 🎮 遊戲餘額 — 立即入帳，可繼續暢玩使用
• ⭐ 積分 — 累積可至積分商城兌換獎品或優惠
• 🎟 摸獎券 — 系統自動綁定當時門店進行中的摸獎券活動，可參與大型摸獎抽好禮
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

    autoRefreshDescription() {
      const desc = (this.activityForm.description || '').trim();
      if (!desc || desc.startsWith('🧧 紅包牆活動玩法說明')) {
        this.activityForm.description = this.getDefaultDescription();
      }
    },

    // 打碼範圍是否配置完成：至少一間門店 + 至少一個打碼來源（機台類別或遊戲平台）
    isScopeConfigured(activity) {
      const depts   = (activity.scope_departments  || []).length;
      const sources = (activity.scope_machine_cats || []).length + (activity.scope_platforms || []).length;
      return depts > 0 && sources > 0;
    },

    generateDisabled(activity) {
      return !!activity.generated_at
        || this.getPrizeTotalQty(activity.id) !== activity.total_slots
        || !this.isScopeConfigured(activity);
    },

    generateTooltip(record) {
      if (record.generated_at) return this.trans.ui.tooltipAlreadyGen;
      if (!this.isScopeConfigured(record)) return this.trans.ui.tooltipScopeRequired;
      const prizeQty = this.getPrizeTotalQty(record.id);
      if (prizeQty !== record.total_slots) {
        return this.sprintf(this.trans.ui.tooltipQtyMismatch, prizeQty, record.total_slots);
      }
      return '';
    },

    beforeImageUpload(file) {
      const ok = ['image/jpeg', 'image/jpg', 'image/png'].includes(file.type);
      if (!ok) { this.$message.error(this.trans.ui.imgTypeError); return false; }
      const sizeOk = file.size / 1024 / 1024 < 5;
      if (!sizeOk) { this.$message.error(this.trans.ui.imgSizeError); return false; }
      return true;
    },

    beforeBannerUpload(file) { return this.beforeImageUpload(file); },
    beforePrizeImageUpload(file) { return this.beforeImageUpload(file); },

    prizeTypeLabel(type) {
      const map = {
        balance:        this.trans.prizeTypeBalance,
        points:         this.trans.prizeTypePoints,
        lottery_ticket: this.trans.prizeTypeLottery,
        physical:       this.trans.prizeTypePhysical,
        empty:          this.trans.prizeTypeEmpty,
      };
      return map[type] || type;
    },

    async doImageUpload(file) {
      const form = new FormData();
      form.append('file', file);
      const res = await this.$request({
        url: '/ex-admin/addons-webman-controller-ChannelRedPacketActivityController/uploadImage',
        method: 'post',
        data: form,
        headers: { 'Content-Type': 'multipart/form-data' },
      });
      if (res.code === 200 && res.data && res.data.url) {
        return res.data.url;
      }
      throw new Error(res.message || res.msg || this.trans.ui.opFailed);
    },

    async handleBannerUpload({ file }) {
      this.bannerUploading = true;
      try {
        this.activityForm.banner_url = await this.doImageUpload(file);
        this.$message.success(this.trans.ui.uploadSuccessBanner);
      } catch (e) {
        this.$message.error(e.message || this.trans.ui.opFailed);
      } finally {
        this.bannerUploading = false;
      }
    },

    async handlePrizeImageUpload({ file }) {
      this.prizeUploading = true;
      try {
        this.prizeForm.prize_image = await this.doImageUpload(file);
        this.$message.success(this.trans.ui.uploadSuccessPrize);
      } catch (e) {
        this.$message.error(e.message || this.trans.ui.opFailed);
      } finally {
        this.prizeUploading = false;
      }
    },

    async handleInjectPrizeImageUpload({ file }) {
      this.injectPrizeUploading = true;
      try {
        this.injectPrizeForm.prize_image = await this.doImageUpload(file);
        this.$message.success(this.trans.ui.uploadSuccessPrize);
      } catch (e) {
        this.$message.error(e.message || this.trans.ui.opFailed);
      } finally {
        this.injectPrizeUploading = false;
      }
    },

    handleCardMenu({ key }, activity) {
      if (key === 'edit')    this.showActivityModal(activity);
      if (key === 'scope')   this.showScopeModal(activity);
      if (key === 'issue')   this.showIssueChanceModal(activity);
      if (key === 'inject')  this.showInjectPrizeModal(activity);
      if (key === 'wall')    this.showWallDrawer(activity);
      if (key === 'chances') this.showChancesDrawer(activity);
      if (key === 'records') this.showRecordDrawer(activity);
    },

    async togglePrizeCard(activity) {
      if (this.expandedCardId === activity.id) {
        this.expandedCardId = null;
      } else {
        this.expandedCardId = activity.id;
        await this.loadPrizeConfigs(activity.id);
      }
    },

    // ── 獎品配置 ─────────────────────────────────────────────────────────────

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
      } catch (e) {
        // 載入失敗時保留空陣列，讓展開列顯示空狀態
      } finally {
        this.prizeLoading = { ...this.prizeLoading, [activityId]: false };
      }
    },

    getPrizeTotalQty(activityId) {
      // 若已展開載入過，用即時計算值；否則用列表返回的 prize_total_qty 避免必須點開才能生成
      if (this.prizeConfigs[activityId]) {
        return this.prizeConfigs[activityId].reduce((s, c) => s + (c.quantity || 0), 0);
      }
      const activity = this.getActivity(activityId);
      return activity ? (activity.prize_total_qty || 0) : 0;
    },

    showPrizeModal(activity, cfg = null) {
      this.currentActivity = activity;
      this.editingPrize    = cfg;
      this.prizeForm = cfg
        ? {
            prize_type:  cfg.prize_type,
            prize_value: parseFloat(cfg.prize_value),
            prize_name:  cfg.prize_name || '',
            prize_image: cfg.prize_image || '',
            quantity:    cfg.quantity,
            sort:        cfg.sort || 0,
          }
        : { prize_type: 'balance', prize_value: 0, prize_name: '', prize_image: '', quantity: 1, sort: 0 };
      this.prizeModalVisible = true;
    },

    async submitPrize() {
      const needValue = ['balance', 'points', 'lottery_ticket'].includes(this.prizeForm.prize_type);
      if (needValue && (!this.prizeForm.prize_value || this.prizeForm.prize_value <= 0)) {
        this.$message.error(this.trans.errPrizeValueRequired);
        return;
      }
      if (!this.prizeForm.quantity || this.prizeForm.quantity < 1) {
        this.$message.error(this.trans.errPrizeQtyRequired);
        return;
      }
      this.prizeSaving = true;
      try {
        const res = await this.$request({
          url:    '/ex-admin/addons-webman-controller-ChannelRedPacketActivityController/savePrizeConfig',
          method: 'post',
          data:   { ...this.prizeForm, activity_id: this.currentActivity.id, id: this.editingPrize?.id },
        });
        if (res.code === 200) {
          this.$message.success(this.trans.ui.saveSuccess);
          this.prizeModalVisible = false;
          await this.loadPrizeConfigs(this.currentActivity.id);
          await this.loadActivities();
        } else {
          this.$message.error(res.message || this.trans.ui.opFailed);
        }
      } catch (e) {
        this.$message.error(e.message || this.trans.ui.opFailed);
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
          this.$message.success(this.trans.ui.deleteSuccessMsg);
          await this.loadPrizeConfigs(activity.id);
          await this.loadActivities();
        } else {
          this.$message.error(res.message);
        }
      } catch (e) {
        this.$message.error(e.message || this.trans.ui.opFailed);
      }
    },

    prizeTypeText(t) {
      return {
        balance:        this.trans.prizeTypeBalance,
        points:         this.trans.prizeTypePoints,
        lottery_ticket: this.trans.prizeTypeLottery,
        physical:       this.trans.prizeTypePhysical,
        empty:          this.trans.prizeTypeEmpty,
      }[t] || t;
    },
    prizeTypeColor(t) {
      return { balance:'green', points:'blue', lottery_ticket:'purple', physical:'orange', empty:'default' }[t] || 'default';
    },

    // ── 生成紅包 ─────────────────────────────────────────────────────────────

    async doGenerate(record) {
      try {
        await this.$request({
          url:    '/ex-admin/addons-webman-controller-ChannelRedPacketActivityController/generateSlots',
          method: 'post',
          data:   { activity_id: record.id },
        });
        this.$message.success(this.trans.msgGenerateSuccess);
        this.loadActivities();
      } catch (e) {
        this.$message.error(e.message || this.trans.ui.opFailed);
      }
    },

    // ── 結束活動 ─────────────────────────────────────────────────────────────

    async doEndActivity(record) {
      try {
        await this.$request({
          url:    '/ex-admin/addons-webman-controller-ChannelRedPacketActivityController/endActivity',
          method: 'post',
          data:   { activity_id: record.id },
        });
        this.$message.success(this.trans.msgEndSuccess);
        this.loadActivities();
      } catch (e) {
        this.$message.error(e.message || this.trans.ui.opFailed);
      }
    },

    // ── 打碼範圍 ─────────────────────────────────────────────────────────────

    async showScopeModal(record) {
      this.scopeActivityId        = record.id;
      this.scopeDepartmentIds     = [];
      this.scopeMachineIds        = [];
      this.scopePlatformIds       = [];
      this.conflictedDepartmentIds = [];
      try {
        const res = await this.$request({
          url:    '/ex-admin/addons-webman-controller-ChannelRedPacketActivityController/getWagerScopes',
          method: 'get',
          params: { activity_id: record.id },
        });
        if (res.code === 200) {
          const scopes         = Array.isArray(res.data) ? res.data : (res.data?.scopes || []);
          const conflictedIds  = res.data?.conflicted_department_ids || [];
          this.conflictedDepartmentIds = conflictedIds.map(Number);
          scopes.forEach(scope => {
            if (scope.scope_type === 'machine_category') this.scopeMachineIds.push(Number(scope.ref_id));
            else if (scope.scope_type === 'game_platform') this.scopePlatformIds.push(Number(scope.ref_id));
            else if (scope.scope_type === 'department')    this.scopeDepartmentIds.push(Number(scope.ref_id));
          });
        }
      } catch (e) {
        this.$message.error(e.message || this.trans.ui.loadFailed);
      }
      this.scopeModalVisible = true;
    },

    async submitScopes() {
      if (!this.scopeDepartmentIds.length) {
        this.$message.error(this.trans.errScopeDeptRequired);
        return;
      }
      if (!this.scopeMachineIds.length && !this.scopePlatformIds.length) {
        this.$message.error(this.trans.errScopeSourceRequired);
        return;
      }
      this.scopeSaving = true;
      try {
        const scopes = [
          ...this.scopeDepartmentIds.map(id => ({ scope_type: 'department',       ref_id: id, game_ids: null })),
          ...this.scopeMachineIds.map(id    => ({ scope_type: 'machine_category', ref_id: id, game_ids: null })),
          ...this.scopePlatformIds.map(id   => ({ scope_type: 'game_platform',    ref_id: id, game_ids: null })),
        ];
        const res = await this.$request({
          url:    '/ex-admin/addons-webman-controller-ChannelRedPacketActivityController/saveWagerScopes',
          method: 'post',
          data:   { activity_id: this.scopeActivityId, scopes },
        });
        this.$message.success(this.trans.msgSaveScopeSuccess);
        this.scopeModalVisible = false;
        // 保存後刷新列表，讓卡片上的參與門店／打碼來源即時更新
        this.loadActivities();
      } catch (e) {
        this.$message.error(e.message || this.trans.ui.opFailed);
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
        this.$message.error(this.trans.errUuidRequired);
        return;
      }
      this.issueChanceSaving = true;
      try {
        const res = await this.$request({
          url:    '/ex-admin/addons-webman-controller-ChannelRedPacketActivityController/issueChance',
          method: 'post',
          data:   {
            activity_id: this.issueChanceActivityId,
            player_uuid: this.issueChanceForm.player_uuid.trim(),
            count:       this.issueChanceForm.count,
          },
        });
        if (res.code === 200) {
          this.$message.success(this.trans.msgIssueChanceSuccess);
          this.issueChanceModalVisible = false;
        } else {
          this.$message.error(res.message);
        }
      } catch (e) {
        this.$message.error(e.message || this.trans.ui.opFailed);
      } finally {
        this.issueChanceSaving = false;
      }
    },

    // ── 注入大獎 ─────────────────────────────────────────────────────────────

    showInjectPrizeModal(record) {
      this.injectPrizeActivityId   = record.id;
      this.injectPrizeForm         = { prize_type: 'balance', prize_value: 0, prize_name: '', prize_image: '', quantity: 1, target_prize_types: [] };
      this.availablePrizeTypes     = [];
      this.injectPrizeTypesLoading = true;
      this.injectPrizeModalVisible = true;
      this.$request({
        url:    '/ex-admin/addons-webman-controller-ChannelRedPacketActivityController/getAvailablePrizeTypes',
        method: 'get',
        params: { activity_id: record.id },
      }).then(res => {
        if (res.code === 200) {
          this.availablePrizeTypes = res.data.types || [];
          this.injectPrizeForm.target_prize_types = this.availablePrizeTypes
            .filter(t => t.available_count > 0)
            .map(t => t.prize_type);
        }
      }).finally(() => {
        this.injectPrizeTypesLoading = false;
      });
    },

    async submitInjectPrize() {
      const form = this.injectPrizeForm;
      if (!form.prize_type) {
        this.$message.error(this.trans.prizeType + ' 為必填');
        return;
      }
      if (['balance','points','lottery_ticket'].includes(form.prize_type) && !(form.prize_value > 0)) {
        this.$message.error(this.trans.prizeValue + ' 必須大於 0');
        return;
      }
      if (!(form.quantity >= 1)) {
        this.$message.error(this.trans.prizeQuantity + ' 至少為 1');
        return;
      }
      if (!form.target_prize_types || form.target_prize_types.length === 0) {
        this.$message.error(this.trans.errInjectNoTargetTypes);
        return;
      }
      this.injectPrizeSaving = true;
      try {
        const res = await this.$request({
          url:    '/ex-admin/addons-webman-controller-ChannelRedPacketActivityController/injectPrize',
          method: 'post',
          data:   {
            activity_id:       this.injectPrizeActivityId,
            prize_type:        form.prize_type,
            prize_value:       form.prize_value,
            prize_name:        form.prize_name,
            prize_image:       form.prize_image || '',
            quantity:          form.quantity,
            target_prize_types: form.target_prize_types,
          },
        });
        if (res.code === 200) {
          this.$message.success(this.trans.msgInjectSuccess);
          this.injectPrizeModalVisible = false;
          // 清除快取，重新載入活動與獎品配置
          const aid = this.injectPrizeActivityId;
          if (this.prizeConfigs[aid]) {
            const updated = { ...this.prizeConfigs };
            delete updated[aid];
            this.prizeConfigs = updated;
          }
          await this.loadActivities();
          if (this.expandedCardId === aid) {
            await this.loadPrizeConfigs(aid);
          }
        } else {
          this.$message.error(res.message);
        }
      } catch (e) {
        this.$message.error(e.message || this.trans.ui.opFailed);
      } finally {
        this.injectPrizeSaving = false;
      }
    },

    // ── 紅包牆格子視圖 ───────────────────────────────────────────────────────

    showWallDrawer(activity) {
      this.wallActivity = activity;
      this.wallPage     = 1;
      this.wallSlots    = [];
      this.wallDrawerVisible = true;
      this.loadWallSlots();
    },

    async loadWallSlots() {
      this.wallLoading = true;
      try {
        const res = await this.$request({
          url:    '/ex-admin/addons-webman-controller-ChannelRedPacketActivityController/getSlots',
          params: { activity_id: this.wallActivity.id },
        });
        if (res.code === 200) {
          this.wallSlots = res.data.slots || [];
        } else {
          this.$message.error(res.message || this.trans.ui.loadFailed);
        }
      } catch (e) {
        this.$message.error(this.trans.ui.loadFailed);
      } finally {
        this.wallLoading = false;
      }
    },

    wallCellStyle(slot) {
      const colorMap = {
        balance:        '#95de64',
        points:         '#69c0ff',
        lottery_ticket: '#b37feb',
        physical:       '#ffd591',
        empty:          '#f0f0f0',
      };
      const bg = colorMap[slot.prize_type] || '#f0f0f0';
      return slot.status === 'claimed'
        ? { background: '#d9d9d9', opacity: '0.55' }
        : { background: bg };
    },

    wallCellTooltip(slot) {
      const typeText = this.prizeTypeText(slot.prize_type);
      let tip = `#${slot.slot_index} · ${typeText}`;
      if (slot.prize_value > 0) tip += ` · ${slot.prize_value}`;
      if (slot.prize_name)      tip += ` · ${slot.prize_name}`;
      if (slot.status === 'claimed' && slot.claimed_at) {
        tip += ` · ${this.trans.ui.wallSlotClaimed} ${slot.claimed_at.slice(0, 16)}`;
      }
      return tip;
    },

    // ── 玩家次數 ─────────────────────────────────────────────────────────────

    showChancesDrawer(activity) {
      this.chancesActivity     = activity;
      this.chancesList         = [];
      this.chancesSearchText   = '';
      this.chancesDrawerVisible = true;
      this.loadPlayerChances();
    },

    async loadPlayerChances() {
      this.chancesLoading = true;
      try {
        const res = await this.$request({
          url:    '/ex-admin/addons-webman-controller-ChannelRedPacketActivityController/getPlayerChances',
          params: { activity_id: this.chancesActivity.id },
        });
        if (res.code === 200) {
          this.chancesList = res.data.players || [];
        } else {
          this.$message.error(res.message || this.trans.ui.loadFailed);
        }
      } catch (e) {
        this.$message.error(this.trans.ui.loadFailed);
      } finally {
        this.chancesLoading = false;
      }
    },

    // ── 中獎記錄 ─────────────────────────────────────────────────────────────

    showRecordDrawer(activity) {
      this.recordActivity      = activity;
      this.recordFilter        = { player_uuid: '', prize_type: '' };
      this.recordPage          = 1;
      this.recordList          = [];
      this.recordTotal         = 0;
      this.recordDrawerVisible = true;
      this.loadRecords();
    },

    async loadRecords() {
      if (!this.recordActivity) return;
      this.recordLoading = true;
      try {
        const res = await this.$request({
          url:    '/ex-admin/addons-webman-controller-ChannelRedPacketActivityController/getActivityRecords',
          method: 'get',
          params: {
            activity_id: this.recordActivity.id,
            page:        this.recordPage,
            page_size:   this.recordPageSize,
            player_uuid: this.recordFilter.player_uuid || '',
            prize_type:  this.recordFilter.prize_type  || '',
          },
        });
        if (res.code === 200) {
          this.recordList  = res.data.list  || [];
          this.recordTotal = res.data.total || 0;
        } else {
          this.$message.error(res.message || this.trans.ui.loadFailed);
        }
      } catch (e) {
        this.$message.error(e.message || this.trans.ui.loadFailed);
      } finally {
        this.recordLoading = false;
      }
    },

    resetRecordFilter() {
      this.recordFilter = { player_uuid: '', prize_type: '' };
      this.recordPage   = 1;
      this.loadRecords();
    },

    onRecordTableChange(pagination) {
      this.recordPage = pagination.current;
      this.loadRecords();
    },

    async doMarkDelivered(record) {
      this.markDelivering = { ...this.markDelivering, [record.id]: true };
      try {
        const res = await this.$request({
          url:    '/ex-admin/addons-webman-controller-ChannelRedPacketActivityController/markPhysicalDelivered',
          method: 'post',
          data:   { id: record.id },
        });
        if (res.code === 200) {
          this.$message.success(this.trans.msgMarkDeliveredSuccess);
          this.loadRecords();
        } else {
          this.$message.error(res.message || this.trans.ui.opFailed);
        }
      } catch (e) {
        this.$message.error(e.message || this.trans.ui.opFailed);
      } finally {
        this.markDelivering = { ...this.markDelivering, [record.id]: false };
      }
    },
  },
};
</script>

<style scoped>
/* 頁面 */
.rpw-page {
  background: #f0f2f5;
  min-height: calc(100vh - 64px);
  padding: 20px 24px;
}

/* 工具列 Panel */
.rpw-header-panel {
  background: #fff;
  border-radius: 8px;
  padding: 16px 20px;
  margin-bottom: 20px;
  box-shadow: 0 1px 4px rgba(0,0,0,0.06);
}

/* 工具列 */
.rpw-toolbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 8px;
}
.rpw-stats { margin-left: auto; }
.rpw-chip {
  display: inline-block;
  padding: 2px 10px;
  border-radius: 10px;
  font-size: 12px;
  font-weight: 500;
  line-height: 20px;
}
.rpw-chip-all { background: #f0f0f0; color: #595959; }
.rpw-chip-on  { background: #e6f7ff; color: #1890ff; border: 1px solid #91d5ff; }
.rpw-chip-dr  { background: #fafafa; color: #8c8c8c; border: 1px solid #d9d9d9; }
.rpw-chip-ed  { background: #fff1f0; color: #cf1322; border: 1px solid #ffa39e; }

/* 卡片 */
.rpw-card { border-radius: 10px; height: 100%; transition: box-shadow 0.2s, transform 0.2s; }
.rpw-card:hover { box-shadow: 0 8px 24px rgba(0,0,0,0.13); transform: translateY(-2px); }
.rpw-card--active { border-top: 3px solid #52c41a !important; }
.rpw-card--draft  { border-top: 3px solid #d9d9d9 !important; }
.rpw-card--ended  { border-top: 3px solid #ff7875 !important; }
.rpw-card-cover { width: 100%; height: 200px; object-fit: cover; display: block; border-radius: 10px 10px 0 0; }
.rpw-card-head { display: flex; align-items: center; overflow: hidden; }
.rpw-card-name { font-size: 16px; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.rpw-card-body { font-size: 14px; }

/* 領取進度塊 */
.rpw-prog-block { margin-bottom: 0; }
.rpw-prog-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 2px; }
.rpw-prog-label { color: #8c8c8c; font-size: 12px; }
.rpw-prog-pct-badge {
  font-size: 12px;
  font-weight: 600;
  color: #595959;
  background: #f5f5f5;
  padding: 1px 8px;
  border-radius: 10px;
}
.rpw-prog-nums-row { display: flex; align-items: baseline; }
.rpw-prog-claimed { font-size: 26px; font-weight: 700; color: #262626; line-height: 1; }
.rpw-prog-denom   { font-size: 13px; color: #8c8c8c; margin-left: 5px; }

/* 2 欄資訊格栅 */
.rpw-meta-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  border: 1px solid #f0f0f0;
  border-radius: 8px;
  overflow: hidden;
  background: #f0f0f0;
  gap: 1px;
  margin-bottom: 14px;
}
.rpw-meta-cell {
  padding: 8px 12px;
  background: #fafafa;
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.rpw-meta-cell--wide { flex-direction: row; align-items: center; gap: 0; }
.rpw-meta-cell-lbl  { font-size: 11px; color: #8c8c8c; white-space: nowrap; }
.rpw-meta-cell-val  { font-size: 15px; font-weight: 600; color: #262626; }
.rpw-meta-cell-time { font-size: 12px; color: #595959; }

/* 獎品配置列 */
.rpw-prize-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 8px 0 6px;
  border-top: 1px solid #f0f0f0;
}
.rpw-prize-row-info { display: flex; align-items: center; }
.rpw-prize-qty-pill {
  display: inline-block;
  font-size: 12px;
  font-weight: 600;
  padding: 1px 8px;
  border-radius: 10px;
  margin-left: 7px;
}
.rpw-prize-qty-pill--ok   { background: #f6ffed; color: #52c41a; border: 1px solid #b7eb8f; }
.rpw-prize-qty-pill--warn { background: #fff7e6; color: #fa8c16; border: 1px solid #ffd591; }

/* 已生成提示條 */
.rpw-gen-badge {
  display: flex;
  align-items: center;
  margin-top: 10px;
  padding: 6px 12px;
  background: #f6ffed;
  border: 1px solid #b7eb8f;
  border-radius: 6px;
  color: #52c41a;
  font-size: 13px;
  font-weight: 500;
}
.rpw-gen-time { margin-left: auto; font-size: 12px; color: #8c8c8c; font-weight: 400; }

/* 操作區 */
.rpw-action-bar {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
  margin-top: 12px;
  padding-top: 12px;
  border-top: 1px solid #f0f0f0;
}

/* 展開：獎品面板 */
.rpw-prize-panel { margin-top: 12px; padding: 12px 16px; background: #fafafa; border-radius: 8px; }

/* 範圍展開面板 */
.rpw-scope-panel { margin-top: 8px; padding: 10px 14px; background: #f5f5f5; border-radius: 8px; }
.rpw-scope-panel-row { display: flex; align-items: flex-start; gap: 8px; margin-bottom: 6px; }
.rpw-scope-panel-row:last-child { margin-bottom: 0; }
.rpw-scope-panel-lbl { flex-shrink: 0; font-size: 12px; color: #8c8c8c; min-width: 68px; padding-top: 2px; }
.rpw-scope-panel-tags { display: flex; flex-wrap: wrap; gap: 0; }
.rpw-prize-panel-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 8px;
}

/* 獎品列表項目 */
.rpw-prize-item {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 8px 0;
  border-bottom: 1px solid #f0f0f0;
  font-size: 13px;
}
.rpw-prize-lft { display: flex; align-items: center; overflow: hidden; flex: 1; min-width: 0; }
.rpw-prize-nm  { color: #262626; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.rpw-prize-vl  { color: #8c8c8c; margin-left: 4px; font-size: 12px; }
.rpw-prize-rgt { display: flex; align-items: center; flex-shrink: 0; margin-left: 8px; }
.rpw-prize-qt  { color: #595959; font-size: 13px; font-weight: 600; min-width: 32px; text-align: right; }
.rpw-prize-empty { color: #bfbfbf; font-size: 13px; padding: 10px 0; text-align: center; }

/* 圖片預覽 */
.rpw-preview-wrap { position: relative; display: inline-block; }
.rpw-preview-img  { max-width: 100%; max-height: 180px; border: 1px solid #d9d9d9; border-radius: 6px; display: block; }
.rpw-prize-preview-img { max-width: 160px; max-height: 120px; border: 1px solid #d9d9d9; border-radius: 4px; display: block; }
.rpw-preview-del  { position: absolute; top: 4px; right: 4px; background: rgba(0,0,0,0.45); border-radius: 4px; }
.rpw-prize-thumb  { width: 28px; height: 28px; object-fit: cover; border-radius: 4px; margin-right: 6px; flex-shrink: 0; }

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
.scope-title     { font-weight: 600; color: #262626; font-size: 13px; }
.scope-sub-title { font-weight: 600; color: #595959; font-size: 12px; margin-bottom: 6px; }
.scope-hint      { font-weight: 400; color: #8c8c8c; font-size: 12px; margin-left: 4px; }
.scope-check-wrap        { background: #fafafa; border: 1px solid #f0f0f0; border-radius: 6px; padding: 8px 12px; }
.scope-chk-row           { padding: 4px 0; line-height: 1.4; }
.scope-machine-type-label { font-size: 11px; color: #8c8c8c; font-weight: 600; margin-bottom: 4px; letter-spacing: 0.5px; }

/* 玩家次數彙總統計 */
.rpw-chances-summary {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 10px;
  margin-bottom: 16px;
  padding: 14px 16px;
  background: #fafafa;
  border: 1px solid #f0f0f0;
  border-radius: 8px;
}
.rpw-chances-stat {
  text-align: center;
  padding: 4px 0;
}
.rpw-chances-stat-val {
  font-size: 26px;
  font-weight: 700;
  color: #262626;
  line-height: 1.1;
}
.rpw-chances-stat-lbl {
  font-size: 11px;
  color: #8c8c8c;
  margin-top: 3px;
}
.rpw-chances-stat-val-pending {
  font-size: 26px;
  font-weight: 700;
  color: #fa8c16;
  line-height: 1.1;
}

/* 紅包牆格子 */
.rpw-wall-cell {
  position: relative;
  border-radius: 6px;
  height: 60px;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  cursor: default;
  transition: transform 0.1s;
  border: 1px solid rgba(0,0,0,0.06);
}
.rpw-wall-cell:hover { transform: scale(1.05); z-index: 1; }
.rpw-wall-cell--claimed { opacity: 0.55; }
.rpw-wall-cell-num {
  position: absolute;
  top: 4px;
  left: 6px;
  font-size: 10px;
  color: rgba(0,0,0,0.45);
  line-height: 1;
}
.rpw-wall-cell-icon { font-size: 18px; color: rgba(0,0,0,0.3); }
</style>
