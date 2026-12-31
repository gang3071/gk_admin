<template>
  <div class="lottery-ticket-container">
    <!-- 頂部操作欄 -->
    <div class="header-actions">
      <a-space>
        <!-- ⭐ 創建活動下拉選單 -->
        <a-dropdown :trigger="['click']">
          <a-button type="primary" :loading="loading">
            <template #icon>
              <plus-outlined/>
            </template>
            {{ trans.createActivity }}
            <down-outlined style="margin-left: 4px; font-size: 10px;"/>
          </a-button>
          <template #overlay>
            <a-menu @click="handleCreateMenuClick">
              <a-menu-item key="new">
                <plus-outlined/>
                {{ trans.createFromScratch || '從零創建' }}
              </a-menu-item>
              <a-menu-item key="copy">
                <copy-outlined/>
                {{ trans.createFromHistory || '從歷史活動創建' }}
              </a-menu-item>
            </a-menu>
          </template>
        </a-dropdown>
        <a-button @click="fetchActivities" :loading="loading">
          <template #icon>
            <reload-outlined/>
          </template>
          {{ trans.refresh }}
        </a-button>
        <a-segmented v-model:value="statusFilter" :options="statusOptions" @change="handleStatusChange"/>
      </a-space>
    </div>

    <!-- 90天提醒 -->
    <a-alert
        :message="trans.only90DaysHint"
        type="info"
        show-icon
        style="margin-top: 12px;"
        banner
    />

    <!-- 載入狀態 -->
    <div v-if="loading && !activities.length" class="loading-container">
      <a-spin size="large"/>
      <div style="margin-top: 10px;">{{ trans.loading }}</div>
    </div>

    <!-- 空狀態 -->
    <a-empty v-else-if="!loading && !activities.length" :description="trans.noActivities">
      <a-button type="primary" @click="showCreateForm">{{ trans.createFirst }}</a-button>
    </a-empty>

    <!-- 活動面板列表 -->
    <a-row v-else :gutter="[16, 16]" style="margin-top: 16px;">
      <a-col
          v-for="activity in activities"
          :key="activity.id"
          :xs="24"
          :sm="24"
          :md="12"
          :lg="12"
          :xl="8"
          :xxl="6"
      >
        <a-card
            hoverable
            class="activity-card"
            :class="getCardClass(activity)"
            style="cursor: pointer;"
            @click="viewActivityDetail(activity)"
        >
          <template #title>
            <div class="card-title">
              <a-tag :color="getStatusColor(activity.status)">
                {{ getStatusText(activity.status) }}
              </a-tag>
              <!-- ⭐ 直播狀態標籤 -->
              <a-tag v-if="activity.live_url && activity.live_status === 1" color="red" style="margin-left: 8px;">
                <play-circle-outlined style="margin-right: 4px;"/>
                {{ trans.liveStreaming || '直播中' }}
              </a-tag>
              <a-tag v-else-if="activity.live_url && activity.live_status === 0" color="blue" style="margin-left: 8px;">
                <video-camera-outlined style="margin-right: 4px;"/>
                {{ trans.notLive || '未開播' }}
              </a-tag>
              <span class="activity-name">{{ activity.name }}</span>
            </div>
          </template>

          <template #extra>
            <a-dropdown :trigger="['click']" @click.stop>
              <a-button type="text" size="small">
                <ellipsis-outlined/>
              </a-button>
              <template #overlay>
                <a-menu @click="(e) => handleMenuClick(e, activity)">
                  <!-- 查看詳情（所有狀態） -->
                  <a-menu-item key="view">
                    <eye-outlined/>
                    {{ trans.viewDetail }}
                  </a-menu-item>

                  <!-- ⭐ 編輯（已關閉活動不顯示編輯按鈕） -->
                  <a-menu-item v-if="activity.status !== 3" key="edit">
                    <edit-outlined/>
                    {{ trans.edit }}
                  </a-menu-item>

                  <!-- ⭐ 打碼範圍（2026-12-31 起各狀態均可修改） -->
                  <a-menu-item key="scope">
                    <control-outlined/>
                    {{ trText('menuScope', '打碼範圍') }}
                  </a-menu-item>

                  <!-- ⭐ 開始開獎（待開獎狀態） -->
                  <a-menu-item v-if="activity.status === 5" key="startDrawing">
                    <play-circle-outlined/>
                    {{ trans.startDrawing || '開始開獎' }}
                  </a-menu-item>

                  <!-- ⭐ 錄入中獎（僅開獎中狀態可操作，錄入即發放） -->
                  <a-menu-item v-if="activity.status === 6" key="record">
                    <trophy-outlined/>
                    {{ trans.recordWin }}
                  </a-menu-item>

                  <!-- 發放獎勵已移除：現在錄入中獎時自動發放 -->

                  <!-- ⭐ 停止開獎（開獎中） -->
                  <a-menu-item key="stopDrawing" v-if="activity.status === 6">
                    <check-circle-outlined/>
                    {{ trans.stopDrawing || '停止開獎' }}
                  </a-menu-item>

                  <!-- 新增/編輯直播地址（所有狀態） -->
                  <a-menu-item key="live">
                    <video-camera-outlined/>
                    {{ activity.live_url ? (trans.ui?.edit_live_url || '編輯直播地址') : trans.addLiveUrl }}
                  </a-menu-item>

                  <!-- 預覽直播（僅當有直播地址時） -->
                  <a-menu-item key="previewLive" v-if="activity.live_url">
                    <play-circle-outlined/>
                    {{ trans.previewLive || '預覽直播' }}
                  </a-menu-item>

                  <!-- ⭐ 開始直播（僅當有直播地址且未開播時） -->
                  <a-menu-item v-if="activity.live_url && activity.live_status === 0" key="startLive">
                    <play-circle-outlined style="color: #52c41a;"/>
                    {{ trans.startLive || '開始直播' }}
                  </a-menu-item>

                  <!-- ⭐ 結束直播（僅當直播中時） -->
                  <a-menu-item v-if="activity.live_status === 1" key="endLive">
                    <stop-outlined style="color: #ff4d4f;"/>
                    {{ trans.endLive || '結束直播' }}
                  </a-menu-item>

                  <!-- 關閉活動（未開始、進行中可關閉） -->
                  <a-menu-item key="close" danger v-if="activity.status === 0 || activity.status === 1">
                    <stop-outlined/>
                    {{ trans.closeActivity }}
                  </a-menu-item>
                </a-menu>
              </template>
            </a-dropdown>
          </template>

          <div class="activity-content">
            <!-- 封面圖片 -->
            <div v-if="activity.cover_image" style="margin-bottom: 12px;">
              <img
                  :src="activity.cover_image"
                  style="width: 100%; height: 150px; object-fit: cover; border-radius: 4px;"
                  :alt="trans.form?.cover_alt || '活動封面'"
              />
            </div>

            <div class="time-info">
              <div class="time-item">
                <clock-circle-outlined style="margin-right: 4px; color: #52c41a;"/>
                <span class="label">{{ trans.startTime }}:</span>
                <span class="value">{{ formatTime(activity.start_time) }}</span>
              </div>
              <div class="time-item">
                <clock-circle-outlined style="margin-right: 4px; color: #ff4d4f;"/>
                <span class="label">{{ trans.endTime }}:</span>
                <span class="value">{{ formatTime(activity.end_time) }}</span>
              </div>
            </div>

            <!-- ⭐ 打碼範圍摘要列（可展開） -->
            <div class="lt-scope-summary">
              <span class="lt-scope-summary-info">
                <span>
                  <home-outlined class="lt-scope-summary-icon"/>
                  <span class="lt-scope-summary-lbl">{{ trText('scopeDeptLabel', '參與門店') }}：</span>
                  <span>
                    <template v-if="!scopeDeptsOf(activity).length">{{ trText('scopeNotSelected', '未選擇') }}</template>
                    <template v-else>{{ sprintf(trText('scopeDeptCount', '%d 間門店'), scopeDeptsOf(activity).length) }}</template>
                  </span>
                </span>
                <span>
                  <control-outlined class="lt-scope-summary-icon"/>
                  <span class="lt-scope-summary-lbl">{{ trText('scopeSourceLabel', '打碼來源') }}：</span>
                  <span>
                    <template v-if="!scopeMachinesOf(activity).length && !scopePlatformsOf(activity).length">{{ trText('scopeNotSelected', '未選擇') }}</template>
                    <template v-else>{{ sprintf(trText('scopeSourceCount', '%d 個來源'), scopeMachinesOf(activity).length + scopePlatformsOf(activity).length) }}</template>
                  </span>
                </span>
              </span>
              <a-button
                  v-if="hasScopeActivity(activity)"
                  size="small"
                  type="link"
                  class="lt-scope-summary-btn"
                  @click.stop="toggleScopePanel(activity.id)"
              >
                {{ expandedScopeCardId === activity.id ? trText('scopeCollapseBtn', '▲ 收起') : trText('scopeExpandBtn', '▼ 展開') }}
              </a-button>
            </div>

            <!-- ⭐ 展開：打碼範圍詳情 -->
            <div v-if="expandedScopeCardId === activity.id" class="lt-scope-panel">
              <div v-if="scopeDeptsOf(activity).length" class="lt-scope-panel-row">
                <span class="lt-scope-panel-lbl">{{ trText('scopeDeptLabel', '參與門店') }}</span>
                <div class="lt-scope-panel-tags">
                  <a-tag v-for="d in scopeDeptsOf(activity)" :key="'sd' + d.id" color="blue" style="margin: 2px;">{{ d.name }}</a-tag>
                </div>
              </div>
              <div v-if="scopeMachinesOf(activity).length || scopePlatformsOf(activity).length" class="lt-scope-panel-row">
                <span class="lt-scope-panel-lbl">{{ trText('scopeSourceLabel', '打碼來源') }}</span>
                <div class="lt-scope-panel-tags">
                  <a-tag v-for="s in scopeMachinesOf(activity)" :key="'sm' + s.id" color="purple" style="margin: 2px;">{{ s.name }}</a-tag>
                  <a-tag v-for="s in scopePlatformsOf(activity)" :key="'sp' + s.id" color="cyan" style="margin: 2px;">{{ s.name }}</a-tag>
                </div>
              </div>
            </div>

            <a-divider style="margin: 12px 0;"/>

            <!-- 統計資訊 -->
            <a-row :gutter="12">
              <a-col :span="8">
                <a-statistic
                    :title="trans.totalTickets || '總發放數量'"
                    :value="activity.total_tickets"
                    :value-style="{ fontSize: '18px', color: '#1890ff' }"
                    style="text-align: center;"
                >
                  <template #prefix>
                    <file-text-outlined/>
                  </template>
                </a-statistic>
              </a-col>
              <a-col :span="8">
                <a-statistic
                    :title="trans.maxTicketNo || '最大券號'"
                    :value="activity.max_ticket_no || '000000'"
                    :value-style="{ fontSize: '18px', color: '#52c41a', fontFamily: 'monospace' }"
                    style="text-align: center;"
                >
                  <template #prefix>
                    <number-outlined/>
                  </template>
                </a-statistic>
              </a-col>
              <a-col :span="8">
                <a-statistic
                    :title="trans.pendingCount || '待發放'"
                    :value="activity.pending_count || 0"
                    :value-style="{ fontSize: '18px', color: activity.pending_count > 0 ? '#ff9800' : '#999' }"
                    style="text-align: center;"
                >
                  <template #prefix>
                    <gift-outlined/>
                  </template>
                </a-statistic>
              </a-col>
            </a-row>

            <!-- 操作按鈕 -->
            <a-space direction="vertical" style="width: 100%; margin-top: 12px;">
              <!-- ⭐ 編輯按鈕已移至下拉菜單 -->

              <!-- ⭐ 發放獎勵按鈕已隱藏：錄入中獎時自動發放，不需要單獨發放按鈕 -->
              <!-- 如果有歷史待發放記錄，請使用下拉菜單中的"發放獎勵"選項 -->

              <!-- 查看發放列表（所有狀態） -->
              <a-button
                  type="default"
                  block
                  @click.stop="showTicketList(activity)"
              >
                <template #icon>
                  <unordered-list-outlined/>
                </template>
                {{ trans.viewTicketList || '查看發放列表' }}
              </a-button>

              <!-- ⭐ 錄入中獎（所有狀態顯示，但未開始/已結束/已關閉時置灰） -->
              <a-button
                  type="primary"
                  block
                  :disabled="activity.status === 0 || activity.status === 2 || activity.status === 3"
                  @click.stop="showRecordModal(activity)"
              >
                <template #icon>
                  <edit-outlined/>
                </template>
                錄入中獎
              </a-button>
            </a-space>

            <a-alert
                v-if="!activity.has_prize_config"
                :message="trans.noPrizeConfig"
                type="warning"
                show-icon
                style="margin-top: 12px;"
            >
              <template #icon>
                <warning-outlined/>
              </template>
            </a-alert>
          </div>
        </a-card>
      </a-col>
    </a-row>

    <!-- ⭐ 選擇歷史活動模態框 -->
    <a-modal
        v-model:visible="historyModalVisible"
        :title="trans.selectHistoryActivity || '選擇歷史活動'"
        width="800px"
        :footer="null"
    >
      <a-spin :spinning="historyLoading">
        <a-list
            :data-source="historyActivities"
            :grid="{ gutter: 16, column: 2 }"
        >
          <template #renderItem="{ item }">
            <a-list-item>
              <a-card
                  hoverable
                  @click="selectHistoryActivity(item)"
                  style="cursor: pointer;"
              >
                <!-- 封面圖 -->
                <div v-if="item.cover_image" style="margin-bottom: 12px;">
                  <img
                      :src="item.cover_image"
                      style="width: 100%; height: 120px; object-fit: cover; border-radius: 4px;"
                      :alt="trans.form?.cover_alt || '活動封面'"
                  />
                </div>
                <a-card-meta>
                  <template #title>
                    <a-tooltip :title="item.name">
                      <div style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                        {{ item.name }}
                      </div>
                    </a-tooltip>
                  </template>
                  <template #description>
                    <div style="font-size: 12px; color: #999;">
                      {{ item.created_at }}
                    </div>
                  </template>
                </a-card-meta>
              </a-card>
            </a-list-item>
          </template>
        </a-list>
        <a-empty v-if="!historyLoading && historyActivities.length === 0" :description="trans.noHistoryActivities || '暫無歷史活動'"/>
      </a-spin>
    </a-modal>

    <!-- 創建/編輯活動抽屜 -->
    <a-drawer
        v-model:visible="formVisible"
        :title="formMode === 'create' ? trans.createActivity : trans.editActivity"
        width="720"
        :body-style="{ paddingBottom: '80px' }"
        @close="handleFormClose"
        @after-visible-change="handleDrawerVisibleChange"
    >
      <a-form
          :model="formData"
          :rules="formRules"
          layout="vertical"
          ref="formRef"
      >
        <a-form-item :label="trans.activityName" name="name">
          <a-input
              v-model:value="formData.name"
              :placeholder="trans.activityNamePlaceholder"
              :maxlength="20"
              show-count
          />
          <div style="margin-top: 4px; color: #999; font-size: 12px;">
            {{ trans.help?.activity_name_hint || '活動名稱將顯示在玩家端，請簡潔明了' }}
          </div>
        </a-form-item>

        <a-form-item :label="trText('descLabel', '玩法說明')" name="description">
          <!-- ⭐ 填入預設說明工具條 -->
          <div class="lt-desc-toolbar">
            <span class="lt-desc-hint">{{ trText('descHint', '展示於玩家端，說明活動規則與獎品種類') }}</span>
            <a-button size="small" type="dashed" @click="fillDefaultDescription">
              <file-text-outlined/>
              {{ trText('descDefaultBtn', '填入預設說明') }}
            </a-button>
          </div>
          <!-- 富文本编辑器（TinyMCE） -->
          <div ref="tinymceContainer" style="position: relative; z-index: 1; min-height: 250px; margin-top: 6px;">
            <!-- ⭐ 初始隐藏 textarea，TinyMCE 初始化后会自动显示编辑器容器 -->
            <textarea ref="tinymceEditor" :placeholder="trText('descPlaceholder', '請輸入活動玩法說明（選填）')" style="width: 100%; opacity: 0; height: 0; position: absolute;"></textarea>
          </div>
          <div style="margin-top: 4px; color: #999; font-size: 12px;">
            {{ trans.help?.description_hint || '活動說明支持富文本格式，可添加圖片、表格等內容' }}
          </div>
        </a-form-item>

        <a-form-item :label="trans.form?.cover_image || '活動封面圖片'">
          <a-upload
              :before-upload="handleBeforeUpload"
              :custom-request="handleCoverUpload"
              :show-upload-list="false"
              accept="image/jpeg,image/png,image/jpg"
          >
            <a-button type="primary">
              <upload-outlined/>
              {{ trans.selectImage || '選擇圖片' }}
            </a-button>
          </a-upload>
          <div style="margin-top: 4px; margin-bottom: 8px; color: #999; font-size: 12px;">
            {{ trans.ui?.cover_hint || '建議尺寸：750x400px，支持jpg、png格式，文件大小不超過2MB' }}
          </div>
          <a-spin :spinning="uploading" style="display: block; margin-top: 8px;">
            <img
                v-if="formData.cover_image"
                :src="formData.cover_image"
                style="max-width: 300px; border: 1px solid #d9d9d9; border-radius: 4px;"
                :alt="trans.ui?.cover_preview_alt || '封面預覽'"
            />
          </a-spin>
        </a-form-item>

        <a-row :gutter="16">
          <a-col :span="12">
            <a-form-item :label="trans.startTime" name="start_time">
              <a-date-picker
                  v-model:value="formData.start_time"
                  show-time
                  format="YYYY-MM-DD HH:mm:ss"
                  value-format="YYYY-MM-DD HH:mm:ss"
                  style="width: 100%;"
                  :placeholder="trans.selectStartTime"
                  :disabled="isRestrictedEdit"
              />
              <div style="margin-top: 4px; color: #999; font-size: 12px;">
                {{ trans.help?.start_time_hint || '玩家可開始打碼獲取摸獎券的時間' }}
              </div>
            </a-form-item>
          </a-col>
          <a-col :span="12">
            <a-form-item :label="trans.endTime" name="end_time">
              <a-date-picker
                  v-model:value="formData.end_time"
                  show-time
                  format="YYYY-MM-DD HH:mm:ss"
                  value-format="YYYY-MM-DD HH:mm:ss"
                  style="width: 100%;"
                  :placeholder="trans.selectEndTime"
                  :disabled="isRestrictedEdit"
              />
              <div style="margin-top: 4px; color: #999; font-size: 12px;">
                {{ trans.help?.end_time_hint || '活動結束後自動進入待開獎狀態' }}
              </div>
            </a-form-item>
          </a-col>
        </a-row>

        <!-- ⭐ 打碼範圍（新建必填：範圍隨「保存活動」一起提交；編輯既有活動請用卡片選單「打碼範圍」） -->
        <a-form-item v-if="formMode === 'create'" :label="trText('wagerScopeTitle', trText('titleWagerScope', '打碼範圍'))">
          <div class="lt-scope-form">
            <div class="lt-desc-toolbar">
              <span>
                <span class="lt-scope-summary-lbl">{{ trText('scopeDeptLabel', '參與門店') }}：</span>
                <span>{{ formScopeDepartmentIds.length ? sprintf(trText('scopeDeptCount', '%d 間門店'), formScopeDepartmentIds.length) : trText('scopeNotSelected', '未選擇') }}</span>
                <span class="lt-scope-summary-lbl" style="margin-left: 12px;">{{ trText('scopeSourceLabel', '打碼來源') }}：</span>
                <span>{{ (formScopeMachineIds.length + formScopePlatformIds.length) ? sprintf(trText('scopeSourceCount', '%d 個來源'), formScopeMachineIds.length + formScopePlatformIds.length) : trText('scopeNotSelected', '未選擇') }}</span>
              </span>
              <a-button size="small" type="dashed" @click="showScopeModal(null)">
                <control-outlined/>
                {{ trText('menuScope', '打碼範圍') }}
              </a-button>
            </div>
            <a-alert
                v-if="!isScopeConfigured"
                type="warning"
                show-icon
                style="margin-top: 8px;"
                :message="trText('tooltipScopeRequired', '打碼範圍尚未設定，請先設定參與門店與打碼來源')"
            />
          </div>
        </a-form-item>

        <!-- VIP等級打碼量配置 -->
        <a-divider>VIP等級打碼量配置</a-divider>

        <!-- ⭐ 非未開始狀態顯示提示 -->
        <a-alert
            v-if="isRestrictedEdit"
            type="warning"
            show-icon
            style="margin-bottom: 16px;"
            message="活動已開始後，VIP配置和獎品等級配置不可修改"
        />

        <a-alert
            v-else
            type="info"
            show-icon
            style="margin-bottom: 16px;"
        >
          <template #message>
            <div>{{ trans.form?.vip_config_hint || '為每個VIP等級配置達到指定打碼量後發放的摸獎券數量' }}</div>
            <div style="margin-top: 4px; font-size: 12px; color: #666;">
              {{ trans.help?.vip_config_detail || '玩家在活動期間累計達到指定打碼量後，系統將自動發放對應數量的摸獎券' }}
            </div>
          </template>
        </a-alert>

        <div v-if="formData.vip_configs && formData.vip_configs.length > 0">
          <div v-for="(config, index) in formData.vip_configs" :key="config.vip_level_id || index" class="vip-config-item">
            <a-row :gutter="12" align="middle">
              <a-col :span="8">
                <a-form-item :label="trans.form?.vip_level || 'VIP等級'" style="margin-bottom: 0;">
                  <a-tag color="blue" style="font-size: 14px; padding: 4px 12px;">
                    {{ config.vip_level_name || getVipLevelName(config.vip_level_id) }}
                  </a-tag>
                </a-form-item>
              </a-col>
              <a-col :span="8">
                <a-form-item :label="trans.form?.bet_amount_required || '所需打碼量'" style="margin-bottom: 0;">
                  <a-input-number
                      v-model:value="config.bet_amount_required"
                      :min="0"
                      :precision="2"
                      style="width: 100%;"
                      placeholder="0.00"
                      :disabled="isRestrictedEdit"
                  />
                </a-form-item>
              </a-col>
              <a-col :span="8">
                <a-form-item :label="trans.form?.ticket_count || '發放券數'" style="margin-bottom: 0;">
                  <a-input-number
                      v-model:value="config.ticket_count"
                      :min="1"
                      :precision="0"
                      style="width: 100%;"
                      placeholder="1"
                      :disabled="isRestrictedEdit"
                  />
                </a-form-item>
              </a-col>
            </a-row>
          </div>
        </div>
        <a-empty v-else :description="trans.ui?.no_vip_data_desc || '暫無VIP等級數據'" style="margin: 20px 0;"/>

        <!-- 獎品等級配置 -->
        <a-divider>{{ trans.prizeLevelConfig }}</a-divider>

        <a-alert
            v-if="!isRestrictedEdit"
            type="info"
            show-icon
            style="margin-bottom: 16px;"
        >
          <template #message>
            <div>{{ trans.form?.prize_config_hint || '配置獎品等級和獎勵金額(僅現金獎勵)' }}</div>
            <div style="margin-top: 4px; font-size: 12px; color: #666;">
              {{ trans.help?.prize_config_detail || '可添加最多10個獎項，開獎時將從所有中獎券號中抽取對應數量的獎品發放給玩家' }}
            </div>
          </template>
        </a-alert>

        <a-form-item v-if="!isRestrictedEdit">
          <a-button type="dashed" block @click="addPrizeLevel">
            <plus-outlined/>
            {{ trans.addPrizeLevel }}
          </a-button>
        </a-form-item>

        <div v-for="(level, index) in formData.prize_levels" :key="index" class="prize-level-item">
          <a-card size="small" :title="`${trans.level} ${index + 1}`" style="margin-bottom: 12px;">
            <template #extra>
              <a-button v-if="!isRestrictedEdit" type="text" danger size="small" @click="removePrizeLevel(index)">
                <delete-outlined/>
              </a-button>
            </template>

            <a-row :gutter="12">
              <a-col :span="8">
                <a-form-item :label="trans.form?.prize_name_label || '獎項名稱'" :required="true">
                  <a-input
                      v-model:value="level.level_name"
                      :placeholder="trans.form?.prize_name_placeholder || '例如：特等獎、一等獎'"
                      :maxlength="20"
                      show-count
                  />
                  <div style="margin-top: 4px; color: #999; font-size: 12px;">
                    {{ trans.help?.prize_name_hint || '自定義獎項名稱，最多20字' }}
                  </div>
                </a-form-item>
              </a-col>
              <a-col :span="8">
                <a-form-item :label="trans.form?.prize_amount_label || '獎勵金額'">
                  <a-input-number
                      v-model:value="level.prize_amount"
                      :min="0"
                      :precision="2"
                      style="width: 100%;"
                      placeholder="0.00"
                      :disabled="isRestrictedEdit"
                  />
                  <div style="margin-top: 4px; color: #999; font-size: 12px;">
                    {{ trans.help?.prize_amount_hint || '中獎玩家將獲得的現金獎勵' }}
                  </div>
                </a-form-item>
              </a-col>
              <a-col :span="8">
                <a-form-item :label="trans.form?.prize_count || '獎品數量'">
                  <a-input-number
                      v-model:value="level.prize_count"
                      :min="0"
                      :precision="0"
                      style="width: 100%;"
                      placeholder="0"
                  />
                  <div style="margin-top: 4px; color: #999; font-size: 12px;">
                    {{ trans.help?.prize_count_hint || '此獎項的獎品總數量' }}
                  </div>
                </a-form-item>
              </a-col>
            </a-row>
          </a-card>
        </div>
      </a-form>

      <div class="drawer-footer">
        <a-button @click="handleFormClose" style="margin-right: 8px;">
          {{ trans.cancel }}
        </a-button>
        <!-- ⭐ 未配置打碼範圍時禁用「保存活動（新建）」並給提示 -->
        <a-tooltip :title="formMode === 'create' && !isScopeConfigured ? trText('tooltipScopeRequired', '打碼範圍尚未設定，請先設定參與門店與打碼來源') : ''">
          <span style="display: inline-block;">
            <a-button
                type="primary"
                @click="handleFormSubmit"
                :loading="submitting"
                :disabled="formMode === 'create' && !isScopeConfigured"
            >
              {{ trans.submit }}
            </a-button>
          </span>
        </a-tooltip>
      </div>
    </a-drawer>

    <!-- 活動詳情抽屜 -->
    <a-drawer
        v-model:visible="detailVisible"
        :title="trans.activityDetail"
        width="600"
    >
      <template v-if="currentActivity">
        <a-descriptions :column="1" bordered>
          <a-descriptions-item :label="trans.activityName">
            {{ currentActivity.name }}
          </a-descriptions-item>
          <a-descriptions-item :label="trans.status">
            <a-tag :color="getStatusColor(currentActivity.status)">
              {{ getStatusText(currentActivity.status) }}
            </a-tag>
          </a-descriptions-item>
          <a-descriptions-item :label="trans.description">
            <div
                v-if="currentActivity.description"
                class="rich-text-content"
                v-html="currentActivity.description"
            />
            <span v-else>-</span>
          </a-descriptions-item>
          <a-descriptions-item :label="trans.timeRange">
            {{ formatTime(currentActivity.start_time) }} ~ {{ formatTime(currentActivity.end_time) }}
          </a-descriptions-item>
          <a-descriptions-item :label="trans.totalTickets">
            {{ currentActivity.total_tickets }}
          </a-descriptions-item>
          <a-descriptions-item :label="trans.usedTickets">
            {{ currentActivity.used_tickets }}
          </a-descriptions-item>
          <a-descriptions-item :label="trans.maxTicketNo">
            <a-tag color="green" style="font-family: monospace; font-size: 16px;">
              {{ currentActivity.max_ticket_no || '000000' }}
            </a-tag>
            <span style="margin-left: 8px; color: #999; font-size: 12px;">
              (抽獎時放球的最大號碼)
            </span>
          </a-descriptions-item>
          <a-descriptions-item :label="trans.usageRate">
            {{ getUsageRate(currentActivity) }}%
          </a-descriptions-item>
        </a-descriptions>

        <!-- 獎品等級列表 -->
        <a-divider>{{ trans.prizeLevelConfig }}</a-divider>
        <a-table
            :columns="prizeColumns"
            :data-source="currentActivity.prize_levels || []"
            :pagination="false"
            size="small"
        >
          <template #bodyCell="{ column, record }">
            <template v-if="column.key === 'level_name'">
              {{ record.level_name }}
            </template>
            <template v-if="column.key === 'prize_amount'">
              {{ formatAmount(record.prize_amount) }}
            </template>
          </template>
        </a-table>

        <!-- VIP等級配置列表 -->
        <a-divider>VIP等級配置</a-divider>
        <a-table
            v-if="currentActivity.vip_configs && currentActivity.vip_configs.length > 0"
            :columns="vipConfigColumns"
            :data-source="currentActivity.vip_configs"
            :pagination="false"
            size="small"
        >
          <template #bodyCell="{ column, record }">
            <template v-if="column.key === 'vip_level_name'">
              {{ getVipLevelName(record.vip_level_id) }}
            </template>
            <template v-if="column.key === 'bet_amount_required'">
              {{ record.bet_amount_required }}
            </template>
            <template v-if="column.key === 'ticket_count'">
              {{ record.ticket_count }}
            </template>
          </template>
        </a-table>
        <a-empty v-else description="未配置VIP等級" />
      </template>
    </a-drawer>

    <!-- 錄入中獎抽屜 - 单个录入模式 -->
    <a-drawer
        v-model:visible="recordVisible"
        :title="trans.modalRecordWinTitle || '錄入中獎記錄'"
        width="600px"
        :body-style="{ paddingBottom: '80px' }"
    >
      <!-- ⭐ 活动信息展示 -->
      <a-alert
          v-if="currentActivityInfo"
          type="info"
          show-icon
          style="margin-bottom: 16px;"
      >
        <template #message>
          <div style="font-weight: bold; font-size: 14px;">{{ currentActivityInfo.name }}</div>
        </template>
        <template #description>
          <div style="margin-top: 8px;">
            <div style="margin-bottom: 4px;">
              <span style="color: #666;">活動時間：</span>
              <span>{{ currentActivityInfo.start_time }} ~ {{ currentActivityInfo.end_time }}</span>
            </div>
            <div>
              <span style="color: #666;">當前最大券號：</span>
              <a-tag color="orange" style="font-size: 13px;">{{ currentActivityInfo.max_ticket_no || '尚未派發' }}</a-tag>
            </div>
          </div>
        </template>
      </a-alert>

      <a-form layout="vertical">
        <!-- 选择奖品等级 -->
        <a-form-item label="選擇獎品等級" required>
          <a-select
              v-model:value="singleRecord.prize_level_id"
              placeholder="請選擇獎品等級"
              style="width: 100%;"
              :loading="prizeLevelStatsLoading"
              @change="handlePrizeLevelChange"
          >
            <a-select-option
                v-for="level in recordPrizeLevels"
                :key="level.id"
                :value="level.id"
                :disabled="level.is_sold_out"
            >
              <span>{{ level.level_name }} - {{ formatAmount(level.prize_amount) }}元</span>
              <span v-if="level.remaining_count !== undefined" style="margin-left: 8px; color: #999;">
                （剩餘：<span :style="{color: level.is_sold_out ? '#ff4d4f' : (level.remaining_count <= 3 ? '#faad14' : '#52c41a')}">{{ level.remaining_count }}</span>/{{ level.total_count }}）
              </span>
            </a-select-option>
          </a-select>
        </a-form-item>

        <!-- 输入券号 -->
        <a-form-item label="中獎券號" required>
          <a-input
              v-model:value="singleRecord.ticket_no"
              placeholder="輸入數字，如: 12 或 000012"
              :loading="singleRecord.loading"
              @blur="querySinglePlayerByTicketNo"
              @keyup.enter="querySinglePlayerByTicketNo"
              @input="clearSinglePlayerInfo"
              style="width: 100%;"
          />
          <div style="margin-top: 4px; color: #999; font-size: 12px;">
            輸入後按Enter或點擊其他地方自動查詢玩家信息
          </div>
        </a-form-item>

        <!-- 玩家信息展示 -->
        <a-form-item v-if="singleRecord.player_info" label="中獎玩家資訊">
          <div style="padding: 12px; background: #f0f5ff; border-radius: 4px; border: 1px solid #d6e4ff;">
            <a-descriptions :column="1" size="small">
              <a-descriptions-item label="玩家UID">
                <a-space>
                  <a-tag color="blue">
                    <user-outlined /> {{ singleRecord.player_info.player_uuid }}
                  </a-tag>
                  <a-button
                      type="link"
                      size="small"
                      @click="copyToClipboard(singleRecord.player_info.player_uuid)"
                      style="padding: 0;"
                  >
                    <copy-outlined /> 複製
                  </a-button>
                </a-space>
              </a-descriptions-item>
              <a-descriptions-item label="玩家真實名稱">
                <a-space>
                  <a-tag color="green">
                    <smile-outlined /> {{ singleRecord.player_info.player_name }}
                  </a-tag>
                  <a-button
                      type="link"
                      size="small"
                      @click="copyToClipboard(singleRecord.player_info.player_name)"
                      style="padding: 0;"
                  >
                    <copy-outlined /> 複製
                  </a-button>
                </a-space>
              </a-descriptions-item>
              <a-descriptions-item label="玩家賬號">
                <a-space>
                  <a-tag color="purple">
                    <safety-outlined /> {{ singleRecord.player_info.player_account }}
                  </a-tag>
                  <a-button
                      type="link"
                      size="small"
                      @click="copyToClipboard(singleRecord.player_info.player_account)"
                      style="padding: 0;"
                  >
                    <copy-outlined /> 複製
                  </a-button>
                </a-space>
              </a-descriptions-item>
              <!-- ⭐ 新增：所屬店家 -->
              <a-descriptions-item label="所屬店家">
                <a-space>
                  <a-tag color="orange">
                    <shop-outlined /> {{ singleRecord.player_info.store_name }}
                  </a-tag>
                  <a-button
                      type="link"
                      size="small"
                      @click="copyToClipboard(singleRecord.player_info.store_name)"
                      style="padding: 0;"
                  >
                    <copy-outlined /> 複製
                  </a-button>
                </a-space>
              </a-descriptions-item>
            </a-descriptions>
          </div>
        </a-form-item>

        <!-- 错误提示 -->
        <a-alert
            v-if="singleRecord.error"
            :message="singleRecord.error"
            type="error"
            closable
            @close="singleRecord.error = null"
            style="margin-bottom: 16px;"
        />

        <!-- 提示信息 -->
        <a-alert
            message="溫馨提示"
            description="錄入後將立即自動發放獎勵到玩家賬戶，請仔細核對券號和玩家信息。"
            type="info"
            show-icon
        />
      </a-form>

      <template #footer>
        <a-space>
          <a-button @click="handleRecordClose">取消</a-button>
          <a-button
              type="primary"
              @click="submitSingleWinRecord"
              :loading="recordSubmitting"
              :disabled="!singleRecord.ticket_no || !singleRecord.prize_level_id || !singleRecord.player_info"
          >
            確認錄入並發放
          </a-button>
        </a-space>
      </template>
    </a-drawer>

    <!-- 發放列表抽屜 -->
    <a-drawer
        v-model:visible="ticketListVisible"
        :title="trans.ticketListTitle || '摸獎券發放列表'"
        width="900px"
        :body-style="{ padding: '16px' }"
    >
      <!-- ⭐ 篩選表單 - 優化樣式 -->
      <a-form layout="inline" style="margin-bottom: 16px;">
        <a-form-item>
          <a-input
              v-model:value="ticketFilter.ticket_no"
              placeholder="券號"
              allow-clear
              style="width: 150px;"
          />
        </a-form-item>
        <a-form-item>
          <a-input
              v-model:value="ticketFilter.player_uuid"
              placeholder="玩家UUID"
              allow-clear
              style="width: 180px;"
          />
        </a-form-item>
        <a-form-item>
          <a-range-picker
              v-model:value="ticketFilter.time_range"
              show-time
              format="YYYY-MM-DD HH:mm:ss"
              :placeholder="['開始時間', '結束時間']"
              style="width: 360px;"
          />
        </a-form-item>
        <a-form-item style="margin: 4px;">
          <a-space :size="8">
            <a-button type="primary" @click="handleTicketSearch">
              <template #icon>
                <search-outlined/>
              </template>
              {{ trans.search || '搜索' }}
            </a-button>
            <a-button @click="handleTicketReset">
              <template #icon>
                <reload-outlined/>
              </template>
              {{ trans.reset || '重置' }}
            </a-button>
          </a-space>
        </a-form-item>
      </a-form>

      <!-- 表格 -->
      <a-table
          :columns="ticketColumns"
          :data-source="ticketList"
          :loading="ticketLoading"
          :pagination="ticketPagination"
          @change="handleTicketTableChange"
          size="small"
          :scroll="{ x: 900 }"
      >
        <template #bodyCell="{ column, record }">
          <template v-if="column.key === 'player_uuid'">
            <a-typography-text copyable>{{ record.player_uuid }}</a-typography-text>
          </template>
          <template v-if="column.key === 'status'">
            <a-tag :color="record.status_color">
              {{ record.status }}
            </a-tag>
          </template>
          <!-- ✅ 后端已返回转换好的文本，直接显示，不需要再转换 -->
        </template>
      </a-table>
    </a-drawer>

    <!-- ⭐ 打碼來源範圍 Modal（狀態 ∈ 進行中/待開獎/開獎中 時為鎖定態） -->
    <a-modal
        v-model:visible="scopeModalVisible"
        :title="trText('scopeTitle', '打碼來源範圍設定')"
        width="720px"
        destroy-on-close
        @cancel="scopeModalVisible = false"
    >
      <!-- 🔒 鎖定態提示條 -->
      <a-alert
          v-if="scopeLocked"
          :message="trText('scopeLockedAlert', '活動進行中，打碼範圍不可修改')"
          type="warning"
          show-icon
          style="margin-bottom: 16px;"
      />
      <a-alert
          v-else
          :message="trText('scopeAlert', '參與門店與打碼來源皆為必填，只有符合勾選條件的打碼才會累積摸獎券。')"
          type="info"
          show-icon
          style="margin-bottom: 16px;"
      />

      <!-- 參與門店 -->
      <div class="lt-scope-title">
        <home-outlined style="margin-right: 6px;"/>{{ trText('scopeDeptTitle', '參與門店') }}<span style="color: #ff4d4f; margin-left: 2px;">*</span>
        <span class="lt-scope-hint">（{{ trText('scopeDeptHint', '必填，至少勾選一間門店') }}）</span>
      </div>
      <div v-if="departmentsOptions.length" class="lt-scope-check-wrap" style="margin-bottom: 8px;">
        <a-checkbox-group v-model:value="scopeDepartmentIds" :disabled="scopeLocked" style="display: flex; flex-wrap: wrap; gap: 4px 16px;">
          <a-checkbox v-for="d in departmentsOptions" :key="'dept' + d.id" :value="d.id" :disabled="scopeLocked">
            {{ d.name }}
          </a-checkbox>
        </a-checkbox-group>
      </div>
      <a-empty v-else :description="trText('scopeNoDept', '無可用門店')" :image-size="40" style="margin-bottom: 8px;"/>

      <a-divider style="margin: 14px 0;"/>

      <!-- 打碼來源 -->
      <div class="lt-scope-title">
        <control-outlined style="margin-right: 6px;"/>{{ trText('scopeSourceTitle', '打碼來源') }}<span style="color: #ff4d4f; margin-left: 2px;">*</span>
        <span class="lt-scope-hint">（{{ trText('scopeSourceHint', '必填，機台類別與遊戲平台合計至少勾選一個') }}）</span>
      </div>
      <a-row :gutter="16" style="margin-top: 12px;">
        <!-- 實體機台：鋼珠 + 斯洛 -->
        <a-col :span="16">
          <div class="lt-scope-sub-title">
            <shop-outlined/>
            {{ trText('scopeMachineTitle', '實體機台類別') }}
          </div>
          <div class="lt-scope-check-wrap">
            <a-checkbox-group v-model:value="scopeMachineIds" :disabled="scopeLocked" style="width: 100%;">
              <a-row :gutter="8">
                <a-col :span="12">
                  <div class="lt-scope-machine-label">{{ trText('scopeSteelBall', '鋼珠') }}</div>
                  <template v-if="steelBallCategories.length">
                    <div v-for="cat in steelBallCategories" :key="'sb' + cat.id" class="lt-scope-chk-row">
                      <a-checkbox :value="cat.id" :disabled="scopeLocked">{{ cat.name }}</a-checkbox>
                    </div>
                  </template>
                  <span v-else style="color: #bfbfbf; font-size: 12px;">{{ trText('scopeNoSteelBall', '無鋼珠類別') }}</span>
                </a-col>
                <a-col :span="12">
                  <div class="lt-scope-machine-label">{{ trText('scopeSlotMachine', '斯洛') }}</div>
                  <template v-if="slotCategories.length">
                    <div v-for="cat in slotCategories" :key="'sl' + cat.id" class="lt-scope-chk-row">
                      <a-checkbox :value="cat.id" :disabled="scopeLocked">{{ cat.name }}</a-checkbox>
                    </div>
                  </template>
                  <span v-else style="color: #bfbfbf; font-size: 12px;">{{ trText('scopeNoSlot', '無斯洛類別') }}</span>
                </a-col>
              </a-row>
            </a-checkbox-group>
          </div>
        </a-col>
        <!-- 電子遊戲平台 -->
        <a-col :span="8">
          <div class="lt-scope-sub-title">
            <desktop-outlined/>
            {{ trText('scopePlatformTitle', '電子遊戲平台') }}
          </div>
          <div v-if="gamePlatformsOptions.length" class="lt-scope-check-wrap">
            <a-checkbox-group v-model:value="scopePlatformIds" :disabled="scopeLocked" style="width: 100%;">
              <div v-for="p in gamePlatformsOptions" :key="'gp' + p.id" class="lt-scope-chk-row">
                <a-checkbox :value="p.id" :disabled="scopeLocked">{{ p.name }}</a-checkbox>
              </div>
            </a-checkbox-group>
          </div>
          <a-empty v-else :description="trText('scopeNoPlatform', '無遊戲平台')" :image-size="40"/>
        </a-col>
      </a-row>

      <!-- 🔒 鎖定態時隱藏保存按鈕 -->
      <template #footer>
        <a-button @click="scopeModalVisible = false">
          {{ trans.cancel }}
        </a-button>
        <a-button v-if="!scopeLocked" type="primary" :loading="scopeSaving" @click="submitScopes">
          {{ trText('saveWagerScope', '保存打碼範圍') }}
        </a-button>
      </template>
    </a-modal>

    <!-- 直播流名稱設定 Modal -->
    <a-modal
        v-model:visible="liveModalVisible"
        :title="trans.ui?.set_live_stream_title || '設置直播流名稱'"
        @ok="submitLiveUrl"
        @cancel="handleLiveModalClose"
        width="700px"
    >
      <a-form layout="vertical">
        <a-alert
            :message="trans.ui?.live_stream_hint || '💡 輸入流名稱後，可生成推流地址供OBS使用'"
            show-icon
            style="margin-bottom: 16px;"
            type="info"
        />

        <!-- 流名稱輸入 -->
        <a-form-item :label="trans.streamName || '流名稱'">
          <a-input
              v-model:value="liveUrlInput"
              :placeholder="trans.streamNamePlaceholder || '例如：mojiangjuan'"
              allow-clear
              @pressEnter="generatePushUrl"
          >
            <template #prefix>
              <video-camera-outlined style="color: #999;"/>
            </template>
            <template #suffix>
              <a-button
                  type="link"
                  size="small"
                  @click="generatePushUrl"
                  :loading="generatingPush"
                  :disabled="!liveUrlInput"
              >
                {{ trans.generatePushUrl || '生成推流地址' }}
              </a-button>
            </template>
          </a-input>
          <div style="margin-top: 8px; color: #999; font-size: 12px;">
            {{ trans.ui?.live_stream_name_hint || '建議使用英文、數字、下劃線、橫線' }}
          </div>
        </a-form-item>

        <!-- ⭐ 推流地址展示區域（生成後顯示） -->
        <div v-if="pushUrlResult" style="margin-top: 16px; padding: 16px; background: #f5f5f5; border-radius: 4px;">
          <a-alert
              :message="trans.pushUrlGenerated || '推流地址生成成功，有效期3天'"
              type="success"
              show-icon
              style="margin-bottom: 16px;"
          />

          <!-- 推流服務器 -->
          <a-form-item :label="trans.pushServer || '推流服務器（URL）'">
            <a-input
                :value="pushUrlResult.push_server"
                readonly
                style="font-family: monospace;"
            >
              <template #addonAfter>
                <a-button
                    type="link"
                    size="small"
                    @click="copyToClipboard(pushUrlResult.push_server)"
                >
                  <copy-outlined />
                  {{ trans.copyPushServer || '複製' }}
                </a-button>
              </template>
            </a-input>
          </a-form-item>

          <!-- 串流密鑰 -->
          <a-form-item :label="trans.streamKey || '串流密鑰（Key）'">
            <a-input
                :value="pushUrlResult.stream_key"
                readonly
                style="font-family: monospace;"
            >
              <template #addonAfter>
                <a-button
                    type="link"
                    size="small"
                    @click="copyToClipboard(pushUrlResult.stream_key)"
                >
                  <copy-outlined />
                  {{ trans.copyStreamKey || '複製' }}
                </a-button>
              </template>
            </a-input>
          </a-form-item>

          <!-- 有效期提示 -->
          <div style="margin-top: 8px; padding: 8px; background: #fff; border-radius: 4px; font-size: 12px; color: #666;">
            <clock-circle-outlined style="margin-right: 4px;" />
            {{ trans.expireTime || '有效期' }}: {{ pushUrlResult.expire_time }}
          </div>

          <!-- OBS配置提示 -->
          <a-alert
              style="margin-top: 12px;"
              type="info"
              show-icon
          >
            <template #message>
              <div style="font-size: 12px;">
                <strong>OBS 推流配置：</strong><br/>
                1. 打開 OBS → 設置 → 推流<br/>
                2. 服務器：複製上方"推流服務器"<br/>
                3. 串流密鑰：複製上方"串流密鑰"
              </div>
            </template>
          </a-alert>
        </div>
      </a-form>
    </a-modal>

    <!-- ⭐ 直播预览 Modal -->
    <a-modal
        v-model:visible="livePreviewVisible"
        :title="(trans.ui?.live_preview_title || '直播預覽 - {name}').replace('{name}', currentActivity?.name || '摸獎券活動')"
        width="90%"
        :footer="null"
        @cancel="closeLivePreview"
        :bodyStyle="{ padding: '0', background: '#000' }"
        :destroyOnClose="true"
    >
      <div v-if="livePreviewUrl" style="position: relative; background: #000;">
        <!-- 直播播放器iframe（使用TCPlayer v5）-->
        <iframe
            :src="getLivePlayerUrl()"
            style="width: 100%; height: 70vh; border: none; display: block;"
            frameborder="0"
            allowfullscreen
        ></iframe>

        <!-- 直播信息栏 -->
        <div style="padding: 16px; background: #1f1f1f; color: #fff;">
          <div style="display: flex; justify-content: space-between; align-items: center;">
            <div>
              <div style="font-size: 16px; font-weight: bold; margin-bottom: 8px;">
                {{ currentActivity?.name }}
              </div>
              <div style="font-size: 12px; color: #999;">
                {{ trans.ui?.live_url_label || '直播地址：' }}{{ livePreviewUrl }}
              </div>
            </div>
            <div>
              <a-button
                  type="primary"
                  size="small"
                  @click="copyLiveUrl"
                  style="margin-right: 8px;"
              >
                <template #icon>
                  <copy-outlined/>
                </template>
                {{ trans.ui?.copy_url || '複製地址' }}
              </a-button>
              <a-button
                  size="small"
                  @click="openInNewTab"
              >
                <template #icon>
                  <link-outlined/>
                </template>
                {{ trans.ui?.open_new_window || '新窗口打開' }}
              </a-button>
            </div>
          </div>
        </div>

        <!-- 協議提示 -->
        <div v-if="livePreviewUrl.startsWith('rtmp://')" style="padding: 12px; background: #fff3cd; border-top: 1px solid #ffc107;">
          <div style="display: flex; align-items: flex-start; color: #856404;">
            <warning-outlined style="font-size: 18px; margin-right: 8px; margin-top: 2px;"/>
            <div>
              <div style="font-weight: bold; margin-bottom: 4px;">{{ trans.ui?.rtmp_protocol_warning || 'RTMP 協議播放提示' }}</div>
              <div style="font-size: 12px; line-height: 1.6;">
                RTMP協議在現代瀏覽器中可能無法播放（需要Flash支持）。<br/>
                建議聯繫騰訊雲客服獲取 <strong>HLS播放地址（.m3u8格式）</strong> 或 <strong>HTTP-FLV格式</strong>，以獲得更好的兼容性。<br/>
                <a href="https://cloud.tencent.com/document/product/267/32733" target="_blank" style="color: #1890ff;">查看騰訊雲直播播放文檔 →</a>
              </div>
            </div>
          </div>
        </div>
      </div>
      <a-empty v-else :description="trans.ui?.no_live_url || '未獲取到直播地址'" />
    </a-modal>

  </div>
</template>

<script>
export default {
  name: 'LotteryTicketActivities',
  props: {
    department_id: Number,
    vip_levels: {
      type: Array,
      default: () => []
    },
    // ⭐ 打碼範圍選項（與 red_packet_wall 相同：由後端 index() 以 attrs 下發）
    departments: {
      type: Array,
      default: () => []
    },
    machine_categories: {
      type: Array,
      default: () => []
    },
    game_platforms: {
      type: Array,
      default: () => []
    },
    trans: {
      type: Object,
      default: () => ({})
    }
  },
  data() {
    return {
      loading: false,
      activities: [],
      statusFilter: 'all',
      formVisible: false,
      tinymceInstance: null, // ⭐ TinyMCE 富文本编辑器实例
      detailVisible: false,
      recordVisible: false,
      ticketListVisible: false,
      liveModalVisible: false,
      liveUrlInput: '',
      liveModalMode: 'update', // 'update' 或 'startDrawing'
      livePreviewVisible: false, // ⭐ 直播预览Modal
      livePreviewUrl: '', // ⭐ 当前预览的直播地址
      livePlayerConfig: null, // ⭐ 播放器配置（包含 License 信息）
      generatingPush: false, // ⭐ 生成推流地址loading状态
      pushUrlResult: null, // ⭐ 推流地址生成结果
      formMode: 'create',
      editingActivityStatus: null,  // ⭐ 当前编辑的活动状态（用于控制字段可编辑性）
      historyModalVisible: false,  // ⭐ 歷史活動選擇Modal
      historyActivities: [],        // ⭐ 歷史活動列表
      historyLoading: false,        // ⭐ 歷史活動載入狀態
      currentActivity: null,
      submitting: false,
      recordSubmitting: false,
      uploading: false,
      recordPrizeLevels: [],
      prizeLevelStatsLoading: false,  // ⭐ 加载奖品等级统计的状态
      ticketList: [],
      ticketLoading: false,
      ticketPagination: {
        current: 1,
        pageSize: 20,
        total: 0,
        showSizeChanger: true,
        showTotal: (total) => `共 ${total} 條`,
      },
      formData: {
        name: '',
        description: '',
        cover_image: '',
        start_time: null,
        end_time: null,
        vip_configs: [],
        prize_levels: []
      },
      recordData: {
        activity_id: null
      },
      formRules: {
        name: [
          {required: true, message: '請輸入活動名稱', trigger: 'blur'},
          {max: 100, message: '活動名稱不能超過100個字符', trigger: 'blur'}
        ],
        start_time: [
          {required: true, message: '請選擇開始時間', trigger: 'change'}
        ],
        end_time: [
          {required: true, message: '請選擇結束時間', trigger: 'change'}
        ]
      },
      recordRules: {
        player_account: [
          {required: true, message: this.trans?.playerAccountPlaceholder || '請輸入玩家帳號', trigger: 'blur'}
        ],
        prize_level_id: [
          {required: true, message: this.trans?.prizeLevelPlaceholder || '請選擇中獎等級', trigger: 'change'}
        ]
      },
      ticketFilter: {
        ticket_no: '',
        player_uuid: '',
        time_range: null,
      },
      ticketColumns: [
        {title: '券號', key: 'ticket_no', dataIndex: 'ticket_no', width: 120, ellipsis: true},
        {title: '玩家', key: 'player_name', dataIndex: 'player_name', width: 100},
        {title: '玩家UUID', key: 'player_uuid', dataIndex: 'player_uuid', width: 150}, // ⭐ 新增
        {title: '來源', key: 'source', dataIndex: 'source', width: 100},
        {title: '狀態', key: 'status', dataIndex: 'status', width: 90},
        {title: '發放時間', key: 'created_at', dataIndex: 'created_at', width: 160},
        {title: '使用時間', key: 'used_at', dataIndex: 'used_at', width: 160},
      ],
      levelNames: [
        '', '特等獎', '一等獎', '二等獎', '三等獎', '四等獎',
        '五等獎', '六等獎', '七等獎', '八等獎', '九等獎'
      ],
      // ⭐ 单个录入数据对象
      singleRecord: {
        prize_level_id: null,      // 选择的奖品等级ID
        ticket_no: '',             // 输入的券号
        player_info: null,         // 查询到的玩家信息
        loading: false,            // 查询loading状态
        error: null                // 错误信息
      },
      // ⭐ 当前活动信息（用于录入表单顶部展示）
      currentActivityInfo: null,

      // ⭐ 打碼範圍 Modal（既有活動走 saveWagerScopes；新建表單模式只暫存到表單）
      scopeModalVisible: false,
      scopeSaving: false,
      scopeRecord: null,          // 打開彈窗的活動（null = 新建表單模式）
      scopeActivityId: null,
      scopeDepartmentIds: [],
      scopeMachineIds: [],
      scopePlatformIds: [],
      // ⭐ 新建表單的打碼範圍（隨 saveActivity 的 scopes 一起提交）
      formScopeDepartmentIds: [],
      formScopeMachineIds: [],
      formScopePlatformIds: [],
      // ⭐ 編輯時的原始時間（C1：進行中不可改時間範圍，提交前再擋一道）
      originalStartTime: null,
      originalEndTime: null,
      // ⭐ 卡片範圍詳情展開狀態
      expandedScopeCardId: null
    };
  },
  computed: {
    // ⭐ 判断是否只能编辑基础信息（活动名称、说明、封面图）
    isRestrictedEdit() {
      // 只有未开始状态(0)可以编辑所有字段
      // 其他状态只能编辑：活动名称、说明、封面图
      return this.formMode === 'edit' && this.editingActivityStatus !== 0;
    },

    statusOptions() {
      return [
        {label: this.trans.allStatus, value: 'all'},
        {label: this.trans.notStarted, value: 0},
        {label: this.trans.ongoing, value: 1},
        {label: this.trans.pendingDraw, value: 5},  // ⭐ 新增：待開獎
        {label: this.trans.drawing, value: 6},      // ⭐ 新增：開獎中
        {label: this.trans.ended, value: 2},
        {label: this.trans.closed, value: 3},
      ];
    },
    prizeColumns() {
      return [
        {title: this.trans.table?.level || '等級', key: 'level_name', dataIndex: 'level_name'},
        {title: this.trans.table?.prize_amount || '獎勵金額', key: 'prize_amount', dataIndex: 'prize_amount'},
      ];
    },
    vipConfigColumns() {
      return [
        {title: this.trans.table?.vip_level || 'VIP等級', key: 'vip_level_name', dataIndex: 'vip_level_id'},
        {title: this.trans.table?.bet_amount_required || '所需打碼量', key: 'bet_amount_required', dataIndex: 'bet_amount_required'},
        {title: this.trans.table?.ticket_count || '發放券數', key: 'ticket_count', dataIndex: 'ticket_count'},
      ];
    },

    // ⭐ 打碼範圍選項
    departmentsOptions() {
      return this.departments || [];
    },
    machineCategoriesOptions() {
      return this.machine_categories || [];
    },
    steelBallCategories() {
      return this.machineCategoriesOptions.filter(c => c.game_type === 2);
    },
    slotCategories() {
      return this.machineCategoriesOptions.filter(c => c.game_type === 1);
    },
    gamePlatformsOptions() {
      return this.game_platforms || [];
    },

    // ⭐ 打碼範圍是否配置完成：至少一間門店 + 至少一個打碼來源（機台類別或遊戲平台）
    isScopeConfigured() {
      return this.formScopeDepartmentIds.length > 0
          && (this.formScopeMachineIds.length > 0 || this.formScopePlatformIds.length > 0);
    },

    // 🔓 2026-12-31 放开：進行中/待開獎/開獎中也可修改打碼範圍（鎖定接線保留，恆為 false）
    // 如需恢復鎖定，改回：return !!this.scopeRecord && [1, 5, 6].includes(Number(this.scopeRecord.status));
    scopeLocked() {
      return false;
    }
  },

  watch: {
    'formData.start_time'() {
      this.autoRefreshDescription();
    },
    'formData.end_time'() {
      this.autoRefreshDescription();
    },
    'formData.vip_configs': {
      handler() {
        this.autoRefreshDescription();
      },
      deep: true
    },
    // 獎項段按 prize_levels 拼，獎項變動時同步預設說明
    'formData.prize_levels': {
      handler() {
        this.autoRefreshDescription();
      },
      deep: true
    }
  },
  mounted() {
    this.fetchActivities();
    this.loadTinyMCE();
  },
  beforeUnmount() {
    // 销毁编辑器实例
    if (this.tinymceInstance) {
      this.tinymceInstance.destroy();
      this.tinymceInstance = null;
    }
  },
  methods: {
    // 加载 TinyMCE 资源
    loadTinyMCE() {
      // 检查是否已加载
      if (window.tinymce) {
        return;
      }

      //  使用 cdnjs（Cloudflare CDN，包含完整资源，路径自动处理）
      const script = document.createElement('script');
      script.src = 'https://cdnjs.cloudflare.com/ajax/libs/tinymce/6.8.3/tinymce.min.js';
      script.onload = () => console.log('✅ TinyMCE 加载成功');
      script.onerror = () => console.error('❌ TinyMCE 加载失败');
      document.head.appendChild(script);
    },

    // 初始化 TinyMCE 编辑器
    initTinyMCE() {
      if (!this.$refs.tinymceEditor) {
        console.error('TinyMCE: 编辑器元素未找到');
        return;
      }

      if (this.tinymceInstance) {
        console.log('TinyMCE: 编辑器实例已存在');
        return;
      }

      console.log('TinyMCE: 开始初始化...');

      // 等待 TinyMCE 加载完成
      let attempts = 0;
      const checkTinyMCE = setInterval(() => {
        attempts++;
        if (window.tinymce) {
          console.log('TinyMCE: 核心库已加载');
          clearInterval(checkTinyMCE);

          // 直接初始化，不加载语言包（先用英文界面测试）
          this.initTinyMCEEditor();
        } else if (attempts > 100) {
          console.error('TinyMCE: 加载超时');
          clearInterval(checkTinyMCE);
        }
      }, 100);
    },

    // 初始化编辑器实例
    initTinyMCEEditor() {
      console.log('TinyMCE: 开始初始化编辑器实例...');
      console.log('TinyMCE: textarea元素', this.$refs.tinymceEditor);

      if (!this.$refs.tinymceEditor) {
        console.error('TinyMCE: textarea 元素不存在！');
        return;
      }

      try {
        window.tinymce.init({
          target: this.$refs.tinymceEditor,

          // ⭐ 必须使用完整的 HTTPS URL
          base_url: 'https://cdnjs.cloudflare.com/ajax/libs/tinymce/6.8.3',
          suffix: '.min',

          // language: 'zh_CN', // 暂时用英文测试
          height: 200,
          min_height: 200,
          menubar: false,
          promotion: false, // 隐藏升级提示

          // ⭐ 强制设置编辑区域高度（防止被 flex 布局挤压）
          resize: true, // 允许手动调整大小
          autoresize_bottom_margin: 0,

          // ⭐ 确保编辑器可编辑
          readonly: false,
          disabled: false,

          // ⭐ 完整插件列表
          plugins: [
            'advlist',        // 高级列表（自定义列表样式）
            'autolink',       // 自动链接识别
            'lists',          // 列表功能
            'link',           // 链接插入
            'image',          // 图片插入
            'charmap',        // 特殊字符
            'preview',        // 预览
            'anchor',         // 锚点
            'searchreplace',  // 查找替换
            'visualblocks',   // 可视化块
            'code',           // 源代码编辑
            'fullscreen',     // 全屏
            'insertdatetime', // 插入日期时间
            'media',          // 媒体（视频/音频）
            'table',          // 表格
            'help',           // 帮助
            'wordcount'       // 字数统计
          ],

          // ⭐ 完整工具栏
          toolbar: 'undo redo | blocks fontsize | ' +
              'bold italic underline strikethrough | forecolor backcolor | ' +
              'alignleft aligncenter alignright alignjustify | ' +
              'bullist numlist outdent indent | ' +
              'link image media table charmap | ' +
              'code preview fullscreen | removeformat help',

          // ⭐ 字体大小选项
          fontsize_formats: '12px 14px 16px 18px 24px 36px 48px',

          // ⭐ 块级元素样式
          block_formats: '段落=p; 标题1=h1; 标题2=h2; 标题3=h3; 标题4=h4; 标题5=h5; 标题6=h6; 预格式化=pre',

          content_style: 'body { font-family:Helvetica,Arial,sans-serif; font-size:14px }',

          // ⭐ 允许内容编辑
          inline: false,

          // ⭐ 自定义图片上传
          images_upload_handler: (blobInfo, progress) => new Promise((resolve, reject) => {
            this.handleTinyMCEImageUpload(blobInfo, progress)
                .then(url => resolve(url))
                .catch(err => reject(err));
          }),

          // ⭐ 编辑器完全初始化后的回调（比 setup 的 init 事件更晚）
          init_instance_callback: (editor) => {
            console.log('TinyMCE: init_instance_callback 执行');

            const container = editor.getContainer();
            const iframe = container.querySelector('iframe');

            console.log('TinyMCE: 容器', container);
            console.log('TinyMCE: iframe', iframe);

            if (iframe) {
              // 强制设置高度
              iframe.style.height = '200px !important';
              iframe.style.minHeight = '200px';
              iframe.style.maxHeight = 'none';
              iframe.style.display = 'block';

              console.log('TinyMCE: iframe 实际高度', iframe.offsetHeight);
              console.log('TinyMCE: iframe 计算样式', window.getComputedStyle(iframe).height);
            }

            // 强制容器也有高度
            if (container) {
              container.style.height = 'auto';
              container.style.minHeight = '250px';
            }

            // ⭐ 关键修复：确保编辑器 body 可编辑
            const editorBody = editor.getBody();
            if (editorBody) {
              editorBody.setAttribute('contenteditable', 'true');
              editorBody.style.pointerEvents = 'auto';
              editorBody.style.userSelect = 'text';

              console.log('TinyMCE: Body contenteditable =', editorBody.getAttribute('contenteditable'));
              console.log('TinyMCE: Body 可编辑性已强制设置');
            }

            // 设置编辑模式
            editor.mode.set('design');

            // 设置初始内容
            if (this.formData.description) {
              editor.setContent(this.formData.description);
            }

            // 聚焦编辑器
            setTimeout(() => {
              editor.focus();
            }, 200);
          },

          // 自动保存内容到 formData
          setup: (editor) => {
            console.log('TinyMCE: setup 回调执行');

            // ⚠️ 移除 setup 中的 init 事件处理，改用 init_instance_callback

            editor.on('change keyup', () => {
              this.formData.description = editor.getContent();
            });

            // 保存实例引用
            this.tinymceInstance = editor;
          }
        }).then((editors) => {
          console.log('TinyMCE: init 完成，编辑器数量:', editors.length);
        }).catch((error) => {
          console.error('TinyMCE: init 失败', error);
        });
      } catch (error) {
        console.error('TinyMCE: 初始化异常', error);
      }
    },
    // 獲取活動列表
    async fetchActivities() {
      this.loading = true;
      try {
        const res = await this.$request({
          url: 'ex-admin/addons-webman-controller-ChannelLotteryTicketActivityController/getActivities',
          method: 'post',
          data: {
            status: this.statusFilter !== 'all' ? this.statusFilter : null
          }
        });

        if (res.code === 200) {
          this.activities = res.data;
        } else {
          this.$message.error(res.data?.content || res.message || res.msg || '獲取活動列表失敗');
        }
      } catch (error) {
        this.$message.error('獲取活動列表失敗');
        console.error(error);
      } finally {
        this.loading = false;
      }
    },

    // 狀態篩選變化
    handleStatusChange() {
      this.fetchActivities();
    },

    // ⭐ 處理創建選單點擊
    handleCreateMenuClick({key}) {
      if (key === 'new') {
        // 從零創建
        this.showCreateForm();
      } else if (key === 'copy') {
        // 從歷史活動創建
        this.showHistoryActivityModal();
      }
    },

    // ⭐ 顯示歷史活動選擇Modal
    async showHistoryActivityModal() {
      this.historyModalVisible = true;
      this.historyLoading = true;
      try {
        const res = await this.$request({
          url: 'ex-admin/addons-webman-controller-ChannelLotteryTicketActivityController/getHistoryActivities',
          method: 'post'
        });
        if (res.code === 200) {
          this.historyActivities = res.data.activities || [];
        } else {
          this.$message.error(res.data?.content || res.message || '獲取歷史活動失敗');
        }
      } catch (error) {
        this.$message.error('獲取歷史活動失敗');
        console.error(error);
      } finally {
        this.historyLoading = false;
      }
    },

    // ⭐ 選擇歷史活動
    async selectHistoryActivity(activity) {
      this.historyModalVisible = false;
      this.formMode = 'create';
      // ⭐ 重置打碼範圍（歷史活動的範圍不複製，需重新設定）
      this.formScopeDepartmentIds = [];
      this.formScopeMachineIds = [];
      this.formScopePlatformIds = [];
      this.originalStartTime = null;
      this.originalEndTime = null;

      // 獲取活動詳情（包含獎品配置和VIP配置）
      const detail = await this.getActivityDetail(activity.id);

      if (!detail) {
        this.$message.error('獲取活動詳情失敗');
        return;
      }

      // 填充表單資料
      this.formData = {
        name: activity.name + ' (副本)',
        description: activity.description || '',
        cover_image: activity.cover_image || '',
        start_time: null,  // 不複製時間，讓使用者設定
        end_time: null,
        vip_configs: detail.vip_configs || this.vip_levels.map(vipLevel => ({
          vip_level_id: vipLevel.id,
          vip_level_name: vipLevel.name,
          bet_amount_required: 0,
          ticket_count: 1
        })),
        prize_levels: detail.prize_levels || []
      };

      // 顯示創建表單
      this.formVisible = true;
      this.$message.success('已載入歷史活動資料，請設定活動時間並提交');

      // ⚠️ 移除此处的初始化，改用 handleDrawerVisibleChange
      // this.$nextTick(() => {
      //   this.initTinyMCE();
      // });
    },

    // 顯示創建表單
    showCreateForm() {
      this.formMode = 'create';
      this.editingActivityStatus = null; // ⭐ 重置编辑状态
      // ⭐ 重置打碼範圍（新建必填，需重新設定）
      this.formScopeDepartmentIds = [];
      this.formScopeMachineIds = [];
      this.formScopePlatformIds = [];
      this.originalStartTime = null;
      this.originalEndTime = null;

      // 初始化VIP配置
      const vipConfigs = this.vip_levels.map(vipLevel => ({
        vip_level_id: vipLevel.id,
        vip_level_name: vipLevel.name,
        bet_amount_required: 0,
        ticket_count: 1
      }));

      this.formData = {
        name: '',
        description: '',
        cover_image: '',
        start_time: null,
        end_time: null,
        vip_configs: vipConfigs,
        prize_levels: []
      };
      this.formVisible = true;

      // ⚠️ 移除此处的初始化，改用 handleDrawerVisibleChange
      // this.$nextTick(() => {
      //   this.initTinyMCE();
      // });
    },

    // 上傳前驗證
    handleBeforeUpload(file) {
      const isImage = file.type === 'image/jpeg' || file.type === 'image/png' || file.type === 'image/jpg';
      if (!isImage) {
        this.$message.error(this.trans.validation?.image_format_error || '只能上傳 JPG/PNG 格式的圖片！');
        return false;
      }
      const isLt2M = file.size / 1024 / 1024 < 2;
      if (!isLt2M) {
        this.$message.error('圖片大小不能超過 2MB！');
        return false;
      }
      return true;
    },

    // 處理封面上傳
    async handleCoverUpload({file}) {
      this.uploading = true;
      const formData = new FormData();
      formData.append('file', file);

      try {
        const res = await this.$request({
          url: 'ex-admin/addons-webman-controller-ChannelLotteryTicketActivityController/uploadCover',
          method: 'post',
          data: formData,
          headers: {
            'Content-Type': 'multipart/form-data'
          }
        });

        if (res.code === 200 && res.data && res.data.url) {
          this.formData.cover_image = res.data.url;
          this.$message.success('圖片上傳成功');
        } else {
          this.$message.error(res.data?.content || res.message || '圖片上傳失敗');
        }
      } catch (error) {
        console.error('上傳失敗:', error);
        this.$message.error('圖片上傳失敗');
      } finally {
        this.uploading = false;
      }
    },

    // ⭐ TinyMCE 图片上传处理
    async handleTinyMCEImageUpload(blobInfo, progress) {
      // 将 blob 转换为 File 对象
      const file = blobInfo.blob();

      // 验证文件类型
      const isImage = /^image\/(jpeg|png|jpg|gif)$/.test(file.type);
      if (!isImage) {
        this.$message.error('只能上傳 JPG/PNG/GIF 格式的圖片！');
        throw new Error('Invalid image format');
      }

      // 验证文件大小（2MB）
      const isLt2M = file.size / 1024 / 1024 < 2;
      if (!isLt2M) {
        this.$message.error('圖片大小不能超過 2MB！');
        throw new Error('Image size exceeds 2MB');
      }

      // 上传图片
      const formData = new FormData();
      formData.append('file', file, blobInfo.filename());

      try {
        // ⭐ 使用活动封面上传 API（支持 GCS 云存储）
        const res = await this.$request({
          url: 'ex-admin/addons-webman-controller-ChannelLotteryTicketActivityController/uploadCover',
          method: 'post',
          data: formData,
          headers: {
            'Content-Type': 'multipart/form-data'
          }
        });

        // 返回格式：{ code: 200, data: { url: '...' } }
        if (res.code === 200 && res.data && res.data.url) {
          this.$message.success('圖片上傳成功');
          return res.data.url; // TinyMCE 需要返回图片 URL
        } else {
          this.$message.error(res.data?.content || res.message || res.msg || '圖片上傳失敗');
          throw new Error(res.data?.content || res.message || 'Upload failed');
        }
      } catch (error) {
        console.error('上傳失敗:', error);
        this.$message.error('圖片上傳失敗');
        throw error;
      }
    },

    // 選單點擊
    handleMenuClick({key}, activity) {
      this.currentActivity = activity;

      switch (key) {
        case 'view':
          this.showDetail(activity);
          break;
        case 'edit':
          this.editActivity(activity);
          break;
        case 'scope':
          this.showScopeModal(activity);
          break;
        case 'startDrawing':
          this.startDrawing(activity);
          break;
        case 'record':
          this.showRecordModal(activity);
          break;
        case 'stopDrawing':
          this.stopDrawing(activity);
          break;
        case 'live':
          this.showLiveModal(activity);
          break;
        case 'previewLive':
          this.previewLive(activity);
          break;
        case 'startLive':
          this.startLiveStream(activity);
          break;
        case 'endLive':
          this.endLiveStream(activity);
          break;
        case 'close':
          this.closeActivity(activity);
          break;
      }
    },

    // 顯示錄入中獎抽屜 - 改为单个录入模式
    async showRecordModal(activity) {
      try {
        // 獲取活動詳情和獎品等級
        const res = await this.$request({
          url: 'ex-admin/addons-webman-controller-ChannelLotteryTicketActivityController/getActivityDetail',
          method: 'post',
          data: {id: activity.id}
        });

        if (res.code === 200 && res.data) {
          const prizeLevels = res.data.prize_levels || [];

          if (prizeLevels.length === 0) {
            this.$message.warning('該活動尚未配置獎品等級');
            return;
          }

          // ⭐ 存储奖品等级列表（供下拉选择使用）
          this.recordPrizeLevels = prizeLevels;

          // ⭐ 加载奖品等级统计（剩余数量）
          await this.loadPrizeLevelStats(activity.id);

          // ⭐ 存储活动信息（用于表单顶部展示）
          this.currentActivityInfo = {
            name: activity.name,
            start_time: activity.start_time,
            end_time: activity.end_time,
            max_ticket_no: activity.max_ticket_no || res.data.max_ticket_no
          };

          // ⭐ 重置单个录入数据
          this.singleRecord = {
            prize_level_id: null,
            ticket_no: '',
            player_info: null,
            loading: false,
            error: null
          };

          this.recordData = {
            activity_id: activity.id
          };

          this.recordVisible = true;
        } else {
          this.$message.error(res.data?.content || res.message || res.msg || '獲取活動詳情失敗');
        }
      } catch (error) {
        this.$message.error('獲取活動詳情失敗');
        console.error(error);
      }
    },

    // ⭐ 加载奖品等级统计（剩余数量）
    async loadPrizeLevelStats(activityId) {
      this.prizeLevelStatsLoading = true;
      try {
        const res = await this.$request({
          url: 'ex-admin/addons-webman-controller-ChannelLotteryTicketActivityController/getPrizeLevelStats',
          method: 'post',
          data: { activity_id: activityId }
        });

        if (res.code === 200 && res.data?.success === true) {
          const stats = res.data.stats || [];

          // ⭐ 将统计信息合并到 recordPrizeLevels
          this.recordPrizeLevels = this.recordPrizeLevels.map(level => {
            const stat = stats.find(s => s.prize_level_id === level.id);
            return {
              ...level,
              total_count: stat?.total_count || 0,
              distributed_count: stat?.distributed_count || 0,
              remaining_count: stat?.remaining_count || 0,
              is_sold_out: stat?.is_sold_out || false
            };
          });
        }
      } catch (error) {
        console.error('[加载奖品统计] 失败:', error);
      } finally {
        this.prizeLevelStatsLoading = false;
      }
    },

    // ⭐ 奖品等级改变时
    handlePrizeLevelChange(value) {
      // 可以在这里添加额外逻辑（如果需要）
    },

    // ⭐ 查询单个玩家信息（单个录入模式）
    async querySinglePlayerByTicketNo() {
      const ticketNo = this.singleRecord.ticket_no?.trim();

      if (!ticketNo) {
        return;
      }

      // 验证：只能包含数字
      if (!/^\d+$/.test(ticketNo)) {
        this.singleRecord.error = '券號只能包含數字，請重新輸入';
        this.singleRecord.ticket_no = '';
        return;
      }

      // 验证：不能超过6位
      if (ticketNo.length > 6) {
        this.singleRecord.error = '券號不能超過6位數字';
        this.singleRecord.ticket_no = '';
        return;
      }

      // 格式化：补齐6位（前面补0）
      this.singleRecord.ticket_no = ticketNo.padStart(6, '0');

      // 查询玩家信息
      this.singleRecord.loading = true;
      this.singleRecord.error = null;
      this.singleRecord.player_info = null;

      try {
        // ⭐ 使用 this.$request（和 getActivityDetail 一样）
        const res = await this.$request({
          url: 'ex-admin/addons-webman-controller-ChannelLotteryTicketActivityController/getPlayerByTicketNo',
          method: 'post',
          data: {
            activity_id: this.recordData.activity_id,
            ticket_no: this.singleRecord.ticket_no
          }
        });

        // ⭐ 统一响应格式判断：通过 code 区分成功和失败
        if (res.code === 200) {
          // ✅ 成功：数据在 res.data
          this.singleRecord.player_info = res.data;
          this.singleRecord.error = null;
        } else {
          // ❌ 失败：错误消息在 res.message
          this.singleRecord.error = res.message || '查詢失敗';
          this.singleRecord.player_info = null;
        }
      } catch (error) {
        // ⭐ this.$request 在 code !== 200 时会 reject
        // 但 reject 的对象就是响应数据本身！
        if (error && error.code && error.message) {
          // 这是正常的业务错误响应
          this.singleRecord.error = error.message || '查詢失敗';
          this.singleRecord.player_info = null;
        } else {
          // 真正的异常错误（网络错误等）
          console.error('System error:', error);
          this.singleRecord.error = '系統錯誤，請聯繫管理員';
          this.singleRecord.player_info = null;
        }
      } finally {
        this.singleRecord.loading = false;
      }
    },

    // ⭐ 清除单个玩家信息
    clearSinglePlayerInfo() {
      this.singleRecord.player_info = null;
      this.singleRecord.error = null;
    },

    // ⭐ 提交单个中奖记录（自动发放）
    async submitSingleWinRecord() {
      if (!this.singleRecord.prize_level_id) {
        this.$message.warning('請選擇獎品等級');
        return;
      }

      if (!this.singleRecord.ticket_no) {
        this.$message.warning('請輸入中獎券號');
        return;
      }

      if (!this.singleRecord.player_info) {
        this.$message.warning('請先查詢玩家信息');
        return;
      }

      this.recordSubmitting = true;

      // ⭐ 调试日志：打印当前选中的奖品等级信息
      const selectedLevel = this.recordPrizeLevels.find(l => l.id === this.singleRecord.prize_level_id);
      console.log('[前端派奖调试] 准备提交', {
        prize_level_id: this.singleRecord.prize_level_id,
        selected_name: selectedLevel?.level_name || '未找到',
        selected_amount: selectedLevel?.prize_amount || 0,
        ticket_no: this.singleRecord.ticket_no,
        all_levels: this.recordPrizeLevels.map(l => ({
          id: l.id,
          name: l.level_name,
          rank: l.level_rank
        }))
      });

      try {
        // ⭐ 使用单个录入专用API
        const res = await this.$request({
          url: 'ex-admin/addons-webman-controller-ChannelLotteryTicketActivityController/recordSingleWinTicket',
          method: 'post',
          data: {
            activity_id: this.recordData.activity_id,
            prize_level_id: this.singleRecord.prize_level_id,
            ticket_no: this.singleRecord.ticket_no
          }
        });

        // ⭐ 调试日志：查看完整响应
        console.log('[录入中奖] 后端响应:', res);

        // ⭐ 简单清晰的响应处理
        // 明确检查 success === true（而不是 !== false），避免 undefined 被当作成功
        if (res.code === 200 && res.data?.success === true) {
          // ✅ 成功
          this.$message.success(res.data?.message || '錄入成功並已自動發放獎勵');

          // ⭐ 重新加载奖品统计，更新剩余数量
          await this.loadPrizeLevelStats(this.recordData.activity_id);

          // 重置单个录入表单，保持抽屉打开
          this.singleRecord = {
            prize_level_id: this.singleRecord.prize_level_id,  // 保留奖品等级选择
            ticket_no: '',
            player_info: null,
            loading: false,
            error: null
          };
        } else {
          // ❌ 失败
          // 优先读取 res.data.message（业务错误），再读取 res.message（HTTP错误）
          const errorMsg = res.data?.message || res.message || res.data?.content || res.msg || '錄入失敗';
          this.$message.error(errorMsg);
        }
      } catch (error) {
        // ⭐ catch 块：可能是网络错误或请求被拦截器处理
        console.error('[录入中奖] 异常:', error);
        console.log('[录入中奖] 异常响应:', error.response);

        // 尝试从 error.response 中提取错误信息
        const errorMsg = error.response?.data?.message
                      || error.response?.message
                      || error.message
                      || '錄入失敗';
        this.$message.error(errorMsg);
      } finally {
        this.recordSubmitting = false;
      }
    },

    // 關閉錄入抽屜
    handleRecordClose() {
      this.recordVisible = false;
      this.recordData = {
        activity_id: null
      };
      this.recordPrizeLevels = [];
      // ⭐ 重置单个录入数据
      this.singleRecord = {
        prize_level_id: null,
        ticket_no: '',
        player_info: null,
        loading: false,
        error: null
      };
      // ⭐ 清空活动信息
      this.currentActivityInfo = null;
    },

    // 顯示直播地址彈窗
    showLiveModal(activity) {
      this.currentActivity = activity;
      this.liveUrlInput = activity.live_url || '';
      this.liveModalMode = 'update';
      this.liveModalVisible = true;
    },

    // 關閉直播地址彈窗
    handleLiveModalClose() {
      this.liveModalVisible = false;
      this.liveUrlInput = '';
      this.pushUrlResult = null; // ⭐ 清空推流地址结果
      this.currentActivity = null;
    },

    // ⭐ 生成推流地址（供OBS使用）
    async generatePushUrl() {
      if (!this.liveUrlInput || !this.liveUrlInput.trim()) {
        this.$message.warning(this.trans.modalStreamNamePrompt || '請輸入流名稱');
        return;
      }

      // 验证流名称格式（只允许字母、数字、下划线、横线）
      if (!/^[a-zA-Z0-9_-]+$/.test(this.liveUrlInput.trim())) {
        this.$message.error(this.trans.error?.invalid_stream_name_format || '流名稱格式錯誤，只能包含英文字母、數字、下劃線、橫線');
        return;
      }

      this.generatingPush = true;

      try {
        const res = await this.$request({
          url: 'ex-admin/addons-webman-controller-ChannelLotteryTicketActivityController/generatePushUrl',
          method: 'post',
          data: {
            stream_name: this.liveUrlInput.trim()
          }
        });

        if (res.code === 0 || res.code === 200) {
          this.pushUrlResult = res.data;
          this.$message.success(this.trans.pushUrlGenerated || '推流地址生成成功');
        } else {
          this.$message.error(res.data?.content || res.message || (this.trans.error?.generate_push_url_failed || '生成推流地址失敗'));
        }
      } catch (error) {
        console.error('生成推流地址失敗:', error);
        this.$message.error(this.trans.error?.generate_push_url_failed || '生成推流地址失敗');
      } finally {
        this.generatingPush = false;
      }
    },

    // ⭐ 複製到剪貼板
    async copyToClipboard(text) {
      try {
        await navigator.clipboard.writeText(text);
        this.$message.success(this.trans.copySuccess || '複製成功');
      } catch (err) {
        // 兼容舊瀏覽器
        const input = document.createElement('textarea');
        input.value = text;
        input.style.position = 'fixed';
        input.style.opacity = 0;
        document.body.appendChild(input);
        input.select();
        document.execCommand('copy');
        document.body.removeChild(input);
        this.$message.success(this.trans.copySuccess || '複製成功');
      }
    },

    // ⭐ 預覽直播
    async previewLive(activity) {
      if (!activity.live_url) {
        this.$message.warning(this.trans.ui?.activity_no_live_url || '該活動尚未設置直播流名稱');
        return;
      }

      // live_url儲存的是流名稱，透過API取得播放器配置
      try {
        const loading = this.$message.loading(this.trans.ui?.generating_live_url || '正在生成直播地址...', 0);

        const res = await this.$request({
          url: 'ex-admin/addons-webman-controller-ChannelLotteryTicketActivityController/getLivePlayerConfig',
          method: 'post',
          data: {
            stream_name: activity.live_url // 流名稱
          }
        });

        loading();

        if (res.code === 0 || res.code === 200) {
          // 使用返回的播放地址
          this.currentActivity = activity;
          this.livePreviewUrl = res.data.play_url; // FLV地址
          this.livePlayerConfig = res.data.player_config; // ⭐ 保存播放器配置（包含 License）
          this.livePreviewVisible = true;

        } else {
          this.$message.error(res.data?.content || res.message || (this.trans.ui?.generate_live_url_failed || '生成直播地址失敗'));
        }
      } catch (error) {
        console.error('生成直播地址失敗:', error);
        this.$message.error(this.trans.ui?.generate_live_url_failed || '生成直播地址失敗');
      }
    },

    // ⭐ 關閉直播預覽
    closeLivePreview() {
      this.livePreviewVisible = false;
      this.livePreviewUrl = '';
      this.livePlayerConfig = null; // ⭐ 清空播放器配置
      this.currentActivity = null;
    },

    // ⭐ 開始直播
    async startLiveStream(activity) {
      try {
        const res = await this.$request({
          url: 'ex-admin/addons-webman-controller-ChannelLotteryTicketActivityController/startLive',
          method: 'post',
          data: {
            activity_id: activity.id
          }
        });

        if (res.code === 200) {
          this.$message.success(res.data.message || '直播已開始，已通知所有玩家');
          this.fetchActivities(); // 刷新活动列表
        } else {
          this.$message.error(res.data?.content || res.message || res.msg || '開始直播失敗');
        }
      } catch (error) {
        console.error('開始直播失敗:', error);
        this.$message.error('開始直播失敗');
      }
    },

    // ⭐ 結束直播
    async endLiveStream(activity) {
      this.$confirm({
        title: this.trans.ui?.end_live_confirm_title || '結束直播',
        content: this.trans.form?.end_live_confirm_content_full || '確認結束直播嗎？結束後玩家將無法繼續觀看。',
        okText: this.trans.form?.confirm_end || '確認結束',
        cancelText: this.trans.cancel || '取消',
        onOk: async () => {
          try {
            const loading = this.$message.loading('正在結束直播...', 0);
            const res = await this.$request({
              url: 'ex-admin/addons-webman-controller-ChannelLotteryTicketActivityController/endLive',
              method: 'post',
              data: {
                activity_id: activity.id
              }
            });

            loading();

            if (res.code === 200) {
              this.$message.success(res.data.message || '直播已結束');
              this.fetchActivities(); // 刷新活动列表
            } else {
              this.$message.error(res.data?.content || res.message || res.msg || '結束直播失敗');
            }
          } catch (error) {
            console.error('結束直播失敗:', error);
            this.$message.error('結束直播失敗');
          }
        }
      });
    },

    // ⭐ 複製直播地址
    async copyLiveUrl() {
      try {
        await navigator.clipboard.writeText(this.livePreviewUrl);
        this.$message.success(this.trans.ui?.live_url_copied || '直播地址已複製到剪貼板');
      } catch (err) {
        // 兼容旧浏览器
        const input = document.createElement('input');
        input.value = this.livePreviewUrl;
        document.body.appendChild(input);
        input.select();
        document.execCommand('copy');
        document.body.removeChild(input);
        this.$message.success(this.trans.ui?.live_url_copied || '直播地址已複製到剪貼板');
      }
    },

    // ⭐ 在新視窗開啟直播
    openInNewTab() {
      const url = this.getLivePlayerUrl();
      window.open(url, '_blank', 'width=1280,height=720');
    },

    // ⭐ 取得直播播放器URL（使用TCPlayer v5）
    getLivePlayerUrl() {
      let url = `/lottery-live-player.html?url=${encodeURIComponent(this.livePreviewUrl)}`;

      // ⭐ 添加 License 参数（如果有）
      if (this.livePlayerConfig) {
        const config = this.livePlayerConfig;

        // 支持多种字段名（licenceUrl, licenseUrl, license）
        const licenseUrl = config.licenceUrl || config.licenseUrl || config.license;
        const licenseKey = config.licenceKey || config.licenseKey;

        if (licenseUrl) {
          url += `&licenseUrl=${encodeURIComponent(licenseUrl)}`;
        }
        if (licenseKey) {
          url += `&licenseKey=${encodeURIComponent(licenseKey)}`;
        }
      }

      return url;
    },

    // 提交直播流名稱
    async submitLiveUrl() {
      const streamName = this.liveUrlInput.trim();

      if (!streamName) {
        this.$message.error(this.trans.form?.live_stream_name_required || '請輸入直播流名稱');
        return;
      }

      // 驗證流名稱格式（只允許英文、數字、底線）
      if (!/^[a-zA-Z0-9_]+$/.test(streamName)) {
        this.$message.error(this.trans.ui?.stream_name_format_error || '流名稱只能包含英文、數字和下劃線');
        return;
      }

      if (streamName.length > 50) {
        this.$message.error(this.trans.ui?.stream_name_too_long || '流名稱不能超過50個字符');
        return;
      }

      try {
        let url;

        if (this.liveModalMode === 'startDrawing') {
          // ⭐ 开始开奖模式
          url = 'ex-admin/addons-webman-controller-ChannelLotteryTicketActivityController/startDrawing';
        } else {
          // 普通更新直播地址模式
          url = 'ex-admin/addons-webman-controller-ChannelLotteryTicketActivityController/updateLiveUrl';
        }

        const res = await this.$request({
          url: url,
          method: 'post',
          data: {
            id: this.currentActivity.id,
            live_url: streamName // 儲存流名稱，不是完整URL
          }
        });

        if (res.code === 200) {
          // ⭐ 使用后端返回的消息
          this.$message.success(res.data?.content || res.message || res.msg || '操作成功');
          this.liveModalVisible = false;
          this.liveUrlInput = '';
          this.liveModalMode = 'update';
          this.currentActivity = null;
          this.fetchActivities();
        } else {
          this.$message.error(res.data?.content || res.message || res.msg || '操作失敗');
        }
      } catch (error) {
        console.error('操作失敗:', error);
        this.$message.error('操作失敗');
      }
    },

    // 查看詳情
    async showDetail(activity) {
      try {
        const res = await this.$request({
          url: 'ex-admin/addons-webman-controller-ChannelLotteryTicketActivityController/getActivityDetail',
          method: 'post',
          data: {id: activity.id}
        });

        if (res.code === 200) {
          this.currentActivity = res.data;
          this.detailVisible = true;
        }
      } catch (error) {
        this.$message.error('獲取活動詳情失敗');
      }
    },

    // 點擊卡片查看詳情
    viewActivityDetail(activity) {
      this.showDetail(activity);
    },

    // ⭐ 批量發放該活動所有已錄入未發放的獎勵
    // showDistributeForm 已移除：現在錄入中獎時自動發放，無需單獨操作

    // ⭐ 獲取活動詳情（通用方法）
    async getActivityDetail(activityId) {
      try {
        const res = await this.$request({
          url: 'ex-admin/addons-webman-controller-ChannelLotteryTicketActivityController/getActivityDetail',
          method: 'post',
          data: {id: activityId}
        });

        if (res.code === 200) {
          return res.data;
        } else {
          this.$message.error(res.data?.content || res.message || '獲取活動詳情失敗');
          return null;
        }
      } catch (error) {
        console.error('獲取活動詳情失敗:', error);
        return null;
      }
    },

    // 編輯活動
    async editActivity(activity) {
      const data = await this.getActivityDetail(activity.id);
      if (!data) {
        this.$message.error('獲取活動詳情失敗');
        return;
      }

      this.formMode = 'edit';
      // ⭐ 保存活动状态，用于控制表单字段的可编辑性
      this.editingActivityStatus = data.status;
      // ⭐ 保存原始時間（C1：狀態 ∈ {1,5,6} 時提交前校驗時間範圍未被改動）
      this.originalStartTime = data.start_time || null;
      this.originalEndTime = data.end_time || null;

      this.formData = {
        id: data.id,
        name: data.name,
        description: data.description,
        cover_image: data.cover_image || '',
        start_time: data.start_time, // DatePicker 使用 value-format 处理字符串
        end_time: data.end_time,
        vip_configs: data.vip_configs || [],
        prize_levels: data.prize_levels || []
      };
      this.formVisible = true;
    },

    // 關閉活動
    closeActivity(activity) {
      this.$confirm({
        title: '確認關閉活動？',
        content: '關閉後活動將立即停止，已發放的摸獎券將無法使用',
        okText: '確認',
        cancelText: '取消',
        onOk: async () => {
          try {
            const res = await this.$request({
              url: 'ex-admin/addons-webman-controller-ChannelLotteryTicketActivityController/closeActivity',
              method: 'post',
              data: {id: activity.id}
            });

            if (res.code === 200) {
              // ⭐ 优先显示后端返回的成功消息，避免硬编码
              this.$message.success(res.data?.content || res.message || res.msg || '活動已關閉');
              this.fetchActivities();
            } else {
              // ⭐ 显示后端返回的具体错误信息（优先从 data.content 获取）
              this.$message.error(res.data?.content || res.message || res.msg || res.data?.message || '關閉活動失敗');
            }
          } catch (error) {
            // catch 块只处理网络错误等异常，不显示业务错误
            console.error('关闭活动异常:', error);
            this.$message.error('網絡異常，請稍後重試');
          }
        }
      });
    },

    // ⭐ 開始開獎（手動觸發）
    startDrawing(activity) {
      // 设置为开奖模式，并弹出直播地址输入框
      this.currentActivity = activity;
      this.liveUrlInput = activity.live_url || '';
      this.liveModalMode = 'startDrawing';
      this.liveModalVisible = true;
    },

    // ⭐ 停止開獎（手動觸發）- 必須二次確認
    async stopDrawing(activity, confirmed = false) {
      let res;

      try {
        res = await this.$request({
          url: 'ex-admin/addons-webman-controller-ChannelLotteryTicketActivityController/stopDrawing',
          method: 'post',
          data: {
            id: activity.id,
            confirmed: confirmed
          }
        });
      } catch (error) {
        // ⭐ ExAdmin 的 $request 会将非200响应作为错误抛出
        // 我们需要从错误中提取响应数据
        // 嘗試多種方式獲取回應資料
        if (error.response?.data) {
          res = error.response.data;
        } else if (error.data) {
          res = error.data;
        } else if (typeof error === 'object' && error.code) {
          res = error;
        } else {
          // 真正的網路錯誤
          this.$message.error('網路錯誤：' + (error.message || '未知錯誤'));
          return;
        }
      }

      // ⭐ 检查是否需要二次确认（使用 need_confirm 标记而非 40001）
      if (res.code === 200 && res.data?.need_confirm) {
        // ⭐ 后端要求二次确认，显示详细统计信息
        const data = res.data;

        // ⭐ 將 \n 字串替換為真正的換行符
        const confirmMessage = (data.confirm_message || '').replace(/\\n/g, '\n');

        // 构建确认内容（保留换行符）
        const contentLines = confirmMessage.split('\n');

        // 如果有录入券号，显示券号列表（最多显示10个）
        let ticketList = '';
        if (data.ticket_nos && data.ticket_nos.length > 0) {
          const displayTickets = data.ticket_nos.slice(0, 10);
          ticketList = '\n\n🎫 已錄入券號：\n' + displayTickets.join(', ');
          if (data.ticket_nos.length > 10) {
            ticketList += ` ...等${data.ticket_nos.length}個`;
          }
        }

        this.$confirm({
          title: data.win_record_count === 0 ? '⚠️ 警告：未錄入中獎券號' : '確認停止開獎',
          content: contentLines.join('\n') + ticketList,
          okText: '確認停止開獎',
          okType: 'danger',
          cancelText: data.win_record_count === 0 ? (this.trans.ui?.cancel_enter_win || '取消，先錄入中獎') : (this.trans.cancel || '取消'),
          width: 520,
          onOk: () => {
            // 用户确认后，带上 confirmed=true 重新调用
            this.stopDrawing(activity, true);
          }
        });
      } else if (res.code === 200) {
        // ⭐ 真正的成功（已确认并停止开奖）
        this.$message.success(res.data?.content || res.message || res.msg || '開獎已停止');
        this.fetchActivities();
      } else {
        this.$message.error(res.data?.content || res.message || res.msg || '停止開獎失敗');
      }
    },

    // 添加獎品等級
    addPrizeLevel() {
      if (this.formData.prize_levels.length >= 10) {
        this.$message.warning('最多只能添加10個獎品等級');
        return;
      }

      this.formData.prize_levels.push({
        level_name: '',  // 用户自定义奖项名称（必填）
        prize_amount: 0,
        prize_count: 0
      });
    },

    // 移除獎品等級
    removePrizeLevel(index) {
      this.formData.prize_levels.splice(index, 1);
    },

    // 表單提交
    async handleFormSubmit() {
      try {
        await this.$refs.formRef.validate();

        // ⭐ 驗證獎品等級配置
        if (this.formData.prize_levels.length === 0) {
          this.$message.error('請至少添加一個獎品等級');
          return;
        }

        // ⭐ 驗證每個獎品的名稱（必填）
        for (let i = 0; i < this.formData.prize_levels.length; i++) {
          const level = this.formData.prize_levels[i];
          if (!level.level_name || level.level_name.trim() === '') {
            this.$message.error(`第 ${i + 1} 個獎品的名稱不能為空`);
            return;
          }
        }

        // 格式化时间（兼容 dayjs 对象和字符串）
        const formatTime = (time) => {
          if (!time) return null;
          if (typeof time === 'string') return time;
          if (time.format) return time.format('YYYY-MM-DD HH:mm:ss');
          return time;
        };

        const startTime = formatTime(this.formData.start_time);
        const endTime = formatTime(this.formData.end_time);

        // 驗證時間（兼容处理）
        if (this.formData.end_time?.isBefore) {
          if (this.formData.end_time.isBefore(this.formData.start_time)) {
            this.$message.error('結束時間必須大於開始時間');
            return;
          }
        } else if (startTime && endTime) {
          if (new Date(endTime) <= new Date(startTime)) {
            this.$message.error('結束時間必須大於開始時間');
            return;
          }
        }

        // ⭐ C1：活動進行中/待開獎/開獎中時時間範圍不可修改（前端先擋一道，後端仍會硬拒絕）
        if (this.formMode === 'edit' && [1, 5, 6].includes(Number(this.editingActivityStatus))) {
          if (startTime !== this.originalStartTime || endTime !== this.originalEndTime) {
            this.$message.error(this.trText('errTimeLocked', '活動進行中，時間範圍不可修改'));
            return;
          }
        }

        // ⭐ 新建必填打碼範圍（未配置時按鈕已禁用，這裡再擋一道）
        if (this.formMode === 'create' && !this.isScopeConfigured) {
          this.$message.error(this.trText('tooltipScopeRequired', '打碼範圍尚未設定，請先設定參與門店與打碼來源'));
          return;
        }

        this.submitting = true;

        const payload = {
          ...this.formData,
          start_time: startTime,
          end_time: endTime,
        };
        if (this.formMode === 'create') {
          // 與 saveWagerScopes 同構：scopes = [{scope_type, ref_id, game_ids: null}]，全量新增
          payload.scopes = this.buildScopeRows(this.formScopeDepartmentIds, this.formScopeMachineIds, this.formScopePlatformIds);
        }

        const res = await this.$request({
          url: 'ex-admin/addons-webman-controller-ChannelLotteryTicketActivityController/saveActivity',
          method: 'post',
          data: payload
        });

        if (res.code === 200) {
          this.$message.success(this.formMode === 'create' ? '創建成功' : '更新成功');
          this.formVisible = false;
          this.fetchActivities();
        } else {
          this.$message.error(res.data?.content || res.message || res.msg || '操作失敗');
        }
      } catch (error) {
        console.error(error);
        // ⭐ $request 抛出的 error 本身就是响应对象
        this.$message.error(error?.message || '操作失敗');
      } finally {
        this.submitting = false;
      }
    },

    // ⭐ Drawer 可见性变化回调（完全打开后初始化编辑器）
    handleDrawerVisibleChange(visible) {
      console.log('TinyMCE: Drawer visible =', visible);

      if (visible) {
        // Drawer 完全打开后，延迟初始化编辑器
        this.$nextTick(() => {
          setTimeout(() => {
            console.log('TinyMCE: Drawer 已完全打开，开始初始化编辑器');
            this.initTinyMCE();
          }, 300); // 给 Drawer 动画留足时间
        });
      } else {
        // Drawer 关闭时彻底销毁编辑器
        console.log('TinyMCE: 开始销毁编辑器...');

        // 方法1：使用实例销毁
        if (this.tinymceInstance) {
          try {
            this.tinymceInstance.destroy();
            console.log('TinyMCE: 实例销毁成功');
          } catch (error) {
            console.error('TinyMCE: 实例销毁失败', error);
          }
          this.tinymceInstance = null;
        }

        // 方法2：使用 tinymce.remove() 清理所有编辑器
        if (window.tinymce && this.$refs.tinymceEditor) {
          try {
            // 获取 textarea 的 ID（如果有）
            const textareaId = this.$refs.tinymceEditor.id;

            // 方法2.1：通过 ID 精准移除
            if (textareaId) {
              window.tinymce.remove('#' + textareaId);
              console.log('TinyMCE: 通过 ID 移除成功 (#' + textareaId + ')');
            }

            // 方法2.2：遍历所有编辑器，确保彻底清理
            const editors = window.tinymce.get();
            if (editors && editors.length > 0) {
              editors.forEach(editor => {
                if (editor.targetElm === this.$refs.tinymceEditor) {
                  window.tinymce.remove(editor);
                  console.log('TinyMCE: 通过遍历移除成功');
                }
              });
            }
          } catch (error) {
            console.error('TinyMCE: tinymce.remove() 清理失败', error);
          }
        }

        // 方法3：清理 textarea 的所有 TinyMCE 标记
        if (this.$refs.tinymceEditor) {
          try {
            // 移除 ID（避免 TinyMCE 缓存旧引用）
            this.$refs.tinymceEditor.removeAttribute('id');

            // 移除所有 data-mce-* 属性
            Array.from(this.$refs.tinymceEditor.attributes).forEach(attr => {
              if (attr.name.startsWith('data-mce-') || attr.name.startsWith('aria-')) {
                this.$refs.tinymceEditor.removeAttribute(attr.name);
              }
            });

            console.log('TinyMCE: textarea 标记清理成功');
          } catch (error) {
            console.error('TinyMCE: textarea 清理失败', error);
          }
        }

        console.log('TinyMCE: 销毁完成');
      }
    },

    // 關閉表單
    handleFormClose() {
      this.formVisible = false;
      this.$refs.formRef?.resetFields();

      // 编辑器会在 handleDrawerVisibleChange(false) 中自动销毁
    },

    // ── 多語言取值（後端 camelCase 鍵可能掛在 trans 根或 trans.ui 等分組下） ─────
    trText(key, fallback) {
      const t = this.trans || {};
      const groups = [t.ui, t, t.message, t.error, t.action, t.title, t.wager_scope, t.help, t.form];
      for (const g of groups) {
        const v = g && g[key];
        if (v !== undefined && v !== null && v !== '') return v;
      }
      return fallback;
    },

    sprintf(fmt, ...args) {
      let i = 0;
      return String(fmt || '').replace(/%d|%s/g, () => args[i++] ?? '');
    },

    applyTpl(tpl, map) {
      return String(tpl || '').replace(/\{(\w+)\}/g, (m, k) => (map[k] !== undefined ? String(map[k]) : m));
    },

    stripHtml(html) {
      return String(html || '').replace(/<[^>]*>/g, '').replace(/&nbsp;/gi, ' ');
    },

    escapeHtml(text) {
      return String(text ?? '')
          .replace(/&/g, '&amp;')
          .replace(/</g, '&lt;')
          .replace(/>/g, '&gt;')
          .replace(/"/g, '&quot;')
          .replace(/'/g, '&#39;');
    },

    // ── 填入預設說明（產出必須是 HTML 段落，富文本裡才不會被壓成一行） ─────────
    getTinyMCEEditor() {
      if (this.tinymceInstance) return this.tinymceInstance;
      try {
        if (window.tinymce && typeof window.tinymce.get === 'function') {
          const editors = window.tinymce.get();
          if (editors && editors.length) return editors[0];
        }
      } catch (e) {
        // 忽略：編輯器尚未初始化
      }
      return null;
    },

    getDefaultDescription() {
      const esc = this.escapeHtml;
      const tr = (k, fb) => this.trText(k, fb);
      const p = (...lines) => '<p>' + lines.filter(Boolean).map(esc).join('<br>') + '</p>';

      const title = tr('descTplTitle', '🎫 摸獎券活動玩法說明');

      // 活動時間：起訖任一有值才出現整段
      const start = this.formData.start_time ? String(this.formData.start_time).slice(0, 16) : '';
      const end = this.formData.end_time ? String(this.formData.end_time).slice(0, 16) : '';
      const timeLine = (start && end)
          ? this.applyTpl(tr('descTplTimeRange', '{start} ～ {end}'), {start, end})
          : start
              ? this.applyTpl(tr('descTplTimeStartOnly', '{start} 起'), {start})
              : end
                  ? this.applyTpl(tr('descTplTimeEndOnly', '至 {end} 止'), {end})
                  : '';
      const timeSection = timeLine
          ? p(tr('descTplTimeLabel', '【活動時間】'), timeLine)
          : '';

      // 參與方式：門檻來自 VIP 配置行（本表單沒有 total_tickets 欄位）
      const vipRows = (this.formData.vip_configs || [])
          .filter(c => (parseFloat(c.bet_amount_required) || 0) > 0);
      const joinLines = [];
      if (vipRows.length) {
        const multi = vipRows.length > 1;
        vipRows.forEach(c => {
          const tpl = multi
              ? tr('descTplJoinAutoNamed', '{name}：每滿 {bet} 元打碼，即可獲得 {ticket} 張摸獎券，達標自動發放。')
              : tr('descTplJoinAuto', '活動期間，每滿 {bet} 元打碼，即可獲得 {ticket} 張摸獎券，達標自動發放。');
          joinLines.push(this.applyTpl(tpl, {
            name: c.vip_level_name || this.getVipLevelName(c.vip_level_id),
            bet: this.formatAmount(c.bet_amount_required),
            ticket: parseInt(c.ticket_count) || 0
          }));
        });
      } else {
        joinLines.push(tr('descTplJoinManual', '活動期間，由工作人員依活動規則手動發放摸獎券。'));
      }
      const joinSection = p(tr('descTplJoinLabel', '【參與方式】'), ...joinLines);

      const claimSection = p(
          tr('descTplClaimLabel', '【領取與使用】'),
          tr('descTplClaimBody', '摸獎券自動綁定發放時的門店，憑券參與開獎，每張券對應一個序號。')
      );

      // 獎項：按 prize_levels 拼（一等獎 …（N 名）…）
      const prizeLines = (this.formData.prize_levels || [])
          .filter(l => l && String(l.level_name || '').trim() !== '')
          .map(l => this.applyTpl(tr('descTplPrizeLine', '{level}　現金 {amount} 元（{count} 名）'), {
            level: String(l.level_name).trim(),
            amount: this.formatAmount(l.prize_amount),
            count: parseInt(l.prize_count) || 0
          }));
      const prizeSection = prizeLines.length
          ? p(tr('descTplPrizeLabel', '【獎項】'), ...prizeLines)
          : '';

      const tipsSection = p(
          tr('descTplTipsLabel', '【溫馨提示】'),
          tr('descTplTip1', '1. 活動期間如有任何疑問，請聯繫客服人員。'),
          tr('descTplTip2', '2. 嚴禁任何作弊或不正當行為，一經查獲將取消參與資格。'),
          tr('descTplTip3', '3. 本活動最終解釋權歸平台所有。')
      );

      return [p(title), timeSection, joinSection, claimSection, prizeSection, tipsSection].filter(Boolean).join('');
    },

    fillDefaultDescription() {
      const html = this.getDefaultDescription();
      this.formData.description = html;
      // ⚠️ 必須走 TinyMCE API 寫入，否則編輯器實例不刷新
      const editor = this.getTinyMCEEditor();
      if (editor && typeof editor.setContent === 'function') {
        editor.setContent(html);
      }
    },

    // 僅當說明為空、或仍以模板首行開頭（未被手改過）時才覆蓋
    autoRefreshDescription() {
      const plain = this.stripHtml(this.formData.description).trim();
      const marker = this.trText('descTplTitle', '🎫 摸獎券活動玩法說明');
      if (!plain || plain.startsWith(marker)) {
        this.fillDefaultDescription();
      }
    },

    // ── 打碼範圍 ─────────────────────────────────────────────────────────────
    scopeDeptsOf(activity) {
      return (activity && activity.scope_departments) || [];
    },
    scopeMachinesOf(activity) {
      return (activity && activity.scope_machine_cats) || [];
    },
    scopePlatformsOf(activity) {
      return (activity && activity.scope_platforms) || [];
    },
    hasScopeActivity(activity) {
      return this.scopeDeptsOf(activity).length > 0
          || this.scopeMachinesOf(activity).length > 0
          || this.scopePlatformsOf(activity).length > 0;
    },
    toggleScopePanel(id) {
      this.expandedScopeCardId = this.expandedScopeCardId === id ? null : id;
    },

    buildScopeRows(depts, machines, platforms) {
      return [
        ...depts.map(id => ({scope_type: 'department', ref_id: id, game_ids: null})),
        ...machines.map(id => ({scope_type: 'machine_category', ref_id: id, game_ids: null})),
        ...platforms.map(id => ({scope_type: 'game_platform', ref_id: id, game_ids: null}))
      ];
    },

    // record = 活動（卡片選單進入）；null = 新建表單模式（只暫存到表單，隨保存活動提交）
    async showScopeModal(record) {
      this.scopeRecord = record || null;
      this.scopeActivityId = record ? record.id : null;
      this.scopeDepartmentIds = [];
      this.scopeMachineIds = [];
      this.scopePlatformIds = [];

      if (record) {
        try {
          const res = await this.$request({
            url: 'ex-admin/addons-webman-controller-ChannelLotteryTicketActivityController/getWagerScopes',
            method: 'post',
            data: {activity_id: record.id}
          });
          if (res.code === 200) {
            const scopes = Array.isArray(res.data) ? res.data : (res.data?.scopes || []);
            scopes.forEach(scope => {
              const id = Number(scope.ref_id);
              if (scope.scope_type === 'machine_category') this.scopeMachineIds.push(id);
              else if (scope.scope_type === 'game_platform') this.scopePlatformIds.push(id);
              else if (scope.scope_type === 'department') this.scopeDepartmentIds.push(id);
            });
          }
        } catch (e) {
          this.$message.error((e && e.message) || this.trans.fetchFailed || '載入失敗');
        }
      } else {
        this.scopeDepartmentIds = [...this.formScopeDepartmentIds];
        this.scopeMachineIds = [...this.formScopeMachineIds];
        this.scopePlatformIds = [...this.formScopePlatformIds];
      }
      this.scopeModalVisible = true;
    },

    async submitScopes() {
      // 鎖定態預留（scopeLocked 恆為 false；如恢復鎖定此處前端先擋一道）
      if (this.scopeLocked) {
        this.$message.error(this.trText('errScopeLocked', '活動進行中，打碼範圍不可修改'));
        return;
      }
      if (!this.scopeDepartmentIds.length) {
        this.$message.error(this.trText('errScopeDeptRequired', '請至少勾選一間參與門店'));
        return;
      }
      if (!this.scopeMachineIds.length && !this.scopePlatformIds.length) {
        this.$message.error(this.trText('errScopeSourceRequired', '請至少勾選一個打碼來源（機台類別或電子遊戲平台）'));
        return;
      }

      // 新建表單模式：只把選擇寫進表單，隨「保存活動」一起提交
      if (!this.scopeActivityId) {
        this.formScopeDepartmentIds = [...this.scopeDepartmentIds];
        this.formScopeMachineIds = [...this.scopeMachineIds];
        this.formScopePlatformIds = [...this.scopePlatformIds];
        this.scopeModalVisible = false;
        return;
      }

      this.scopeSaving = true;
      try {
        const res = await this.$request({
          url: 'ex-admin/addons-webman-controller-ChannelLotteryTicketActivityController/saveWagerScopes',
          method: 'post',
          data: {
            activity_id: this.scopeActivityId,
            scopes: this.buildScopeRows(this.scopeDepartmentIds, this.scopeMachineIds, this.scopePlatformIds)
          }
        });
        if (res.code === 200) {
          this.$message.success(this.trText('msgSaveScopeSuccess', '打碼範圍設定成功'));
          this.scopeModalVisible = false;
          // 保存後刷新整個列表，讓卡片上的參與門店／打碼來源即時更新
          this.fetchActivities();
        } else {
          this.$message.error(res.data?.content || res.message || res.msg || '操作失敗');
        }
      } catch (e) {
        this.$message.error((e && e.message) || '操作失敗');
      } finally {
        this.scopeSaving = false;
      }
    },

    // 工具方法
    getCardClass(activity) {
      const classes = [];
      if (activity.status === 0) classes.push('card-not-started');
      if (activity.status === 1) classes.push('card-ongoing');
      if (activity.status === 5) classes.push('card-pending-draw');  // ⭐ 新增：待开奖样式
      if (activity.status === 6) classes.push('card-drawing');       // ⭐ 新增：开奖中样式
      if (activity.status === 2 || activity.status === 3) classes.push('card-ended');
      return classes.join(' ');
    },

    getStatusColor(status) {
      const colors = {
        0: 'blue',      // 未开始
        1: 'green',     // 进行中
        5: 'orange',    // 待开奖 ⭐ 新增
        6: 'purple',    // 開獎中
        2: 'default',   // 已结束
        3: 'red'        // 已關閉
      };
      return colors[status] || 'default';
    },

    getStatusText(status) {
      const texts = {
        0: this.trans.notStarted,
        1: this.trans.ongoing,
        5: this.trans.pendingDraw,  // ⭐ 新增：待开奖状态
        6: this.trans.drawing,      // ⭐ 修复：开奖中状态
        2: this.trans.ended,
        3: this.trans.closed
      };
      return texts[status] || this.trans.statusUnknown || '未知狀態';
    },

    getUsageRate(activity) {
      if (activity.total_tickets === 0) return '0.00';
      return ((activity.used_tickets / activity.total_tickets) * 100).toFixed(2);
    },

    // 格式化金额显示（整数不显示小数位）
    formatAmount(amount) {
      if (!amount && amount !== 0) return '0';
      const num = parseFloat(amount);
      // 判断是否为整数
      if (Math.floor(num) === num) {
        // 整数：不显示小数位
        return num.toLocaleString('en-US', {minimumFractionDigits: 0, maximumFractionDigits: 0});
      } else {
        // 小数：显示两位小数
        return num.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
      }
    },

    getProgressStatus(activity) {
      const rate = parseFloat(this.getUsageRate(activity));
      if (rate === 100) return 'success';
      if (rate >= 80) return 'normal';
      return 'active';
    },

    getProgressColor(activity) {
      const rate = parseFloat(this.getUsageRate(activity));
      if (rate >= 80) return '#52c41a';
      if (rate >= 50) return '#1890ff';
      return '#faad14';
    },

    formatTime(time) {
      if (!time) return '';
      // 使用原生JavaScript格式化時間
      const date = new Date(time);
      const year = date.getFullYear();
      const month = String(date.getMonth() + 1).padStart(2, '0');
      const day = String(date.getDate()).padStart(2, '0');
      const hour = String(date.getHours()).padStart(2, '0');
      const minute = String(date.getMinutes()).padStart(2, '0');
      return `${year}-${month}-${day} ${hour}:${minute}`;
    },

    getLevelName(rank) {
      return this.levelNames[rank] || `等級${rank}`;
    },

    getVipLevelName(vipLevelId) {
      const vipLevel = this.vip_levels.find(v => v.id === vipLevelId);
      return vipLevel ? vipLevel.name : `VIP${vipLevelId}`;
    },

    // 顯示發放列表
    async showTicketList(activity) {
      this.currentActivity = activity;
      this.ticketListVisible = true;
      this.ticketPagination.current = 1;

      // ⭐ 重置筛选条件
      this.ticketFilter = {
        ticket_no: '',
        player_uuid: '',
        time_range: null,
      };

      await this.fetchTicketList(activity.id);
    },

    // 獲取發放列表
    async fetchTicketList(activityId, page = 1) {
      this.ticketLoading = true;
      try {
        // ⭐ 准备筛选参数
        const requestData = {
          activity_id: activityId,
          page: page,
          size: this.ticketPagination.pageSize,
          ticket_no: this.ticketFilter.ticket_no || undefined,
          player_uuid: this.ticketFilter.player_uuid || undefined,
        };

        // ⭐ 時間範圍參數
        if (this.ticketFilter.time_range && this.ticketFilter.time_range.length === 2) {
          requestData.start_time = this.ticketFilter.time_range[0].format('YYYY-MM-DD HH:mm:ss');
          requestData.end_time = this.ticketFilter.time_range[1].format('YYYY-MM-DD HH:mm:ss');
        }

        const res = await this.$request({
          url: 'ex-admin/addons-webman-controller-ChannelLotteryTicketActivityController/getTicketList',
          method: 'post',
          data: requestData
        });

        if (res.code === 200) {
          this.ticketList = res.data.list || [];
          this.ticketPagination.total = res.data.total || 0;
          this.ticketPagination.current = page;
        } else {
          this.$message.error(res.data?.content || res.message || res.msg || '獲取列表失敗');
        }
      } catch (error) {
        this.$message.error('獲取列表失敗');
        console.error(error);
      } finally {
        this.ticketLoading = false;
      }
    },

    // ⭐ 搜尋按鈕點擊
    handleTicketSearch() {
      this.ticketPagination.current = 1;
      this.fetchTicketList(this.currentActivity.id, 1);
    },

    // ⭐ 重置按鈕點擊
    handleTicketReset() {
      this.ticketFilter = {
        ticket_no: '',
        player_uuid: '',
        time_range: null,
      };
      this.ticketPagination.current = 1;
      this.fetchTicketList(this.currentActivity.id, 1);
    },

    // 表格分頁變化（翻頁 / 切換每頁條數）
    handleTicketTableChange(pagination) {
      // ⭐ 同步 pageSize：切换每页条数后按新条数重新拉取（否则永远停在 20 条/页）
      this.ticketPagination.current = pagination.current;
      this.ticketPagination.pageSize = pagination.pageSize;
      this.fetchTicketList(this.currentActivity.id, pagination.current);
    },

    // 獲取券狀態文本
    getTicketStatusText(status) {
      const statusMap = {
        0: '未使用',
        1: '已使用',
        2: '已過期'
      };
      return statusMap[status] || '未知';
    },

    // 獲取券狀態顏色
    getTicketStatusColor(status) {
      const colorMap = {
        0: 'green',
        1: 'default',
        2: 'red'
      };
      return colorMap[status] || 'default';
    },

    // 獲取來源文本
    getSourceText(source) {
      const sourceMap = {
        'betting': '打碼獲得',
        'recharge': '充值贈送',
        'activity': '活動贈送',
        'manual': '手動發放'
      };
      return sourceMap[source] || '未知來源';
    }
  }
};
</script>

<style scoped>
.lottery-ticket-container {
  padding: 16px;
  background: #f0f2f5;
  min-height: calc(100vh - 64px);
}

.header-actions {
  background: #fff;
  padding: 16px;
  border-radius: 4px;
  margin-bottom: 16px;
}

.loading-container {
  text-align: center;
  padding: 60px 0;
  background: #fff;
  border-radius: 4px;
}

.activity-card {
  height: 100%;
  transition: all 0.3s;
  border-radius: 8px;
}

.activity-card:hover {
  transform: translateY(-4px);
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
}

.card-not-started {
  border-left: 4px solid #1890ff;
}

.card-ongoing {
  border-left: 4px solid #52c41a;
}

.card-pending-draw {
  border-left: 4px solid #fa8c16; /* ⭐ 新增：待开奖 - 橙色 */
  background: linear-gradient(to right, #fff7e6 0%, #ffffff 10%);
}

.card-drawing {
  border-left: 4px solid #722ed1; /* ⭐ 新增：开奖中 - 紫色 */
  background: linear-gradient(to right, #f9f0ff 0%, #ffffff 10%);
}

.card-ended {
  border-left: 4px solid #d9d9d9;
}

.card-title {
  display: flex;
  align-items: center;
  gap: 8px;
}

.activity-name {
  font-weight: 500;
  font-size: 16px;
}

.activity-content {
  min-height: 280px;
}

.time-info {
  font-size: 13px;
  color: #666;
}

.time-item {
  display: flex;
  align-items: center;
  margin-bottom: 8px;
}

.time-item .label {
  margin-right: 4px;
  color: #999;
}

.time-item .value {
  color: #333;
}

.vip-config-item {
  margin-bottom: 16px;
  padding: 16px;
  background: #fafafa;
  border: 1px solid #e8e8e8;
  border-radius: 6px;
  transition: all 0.3s;
}

.vip-config-item:hover {
  background: #f0f0f0;
  border-color: #d9d9d9;
}

.prize-level-item {
  margin-bottom: 12px;
}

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

:deep(.ant-card-head) {
  border-bottom: 1px solid #f0f0f0;
}

:deep(.ant-statistic-title) {
  font-size: 12px;
  color: #999;
}

:deep(.ant-progress-text) {
  font-size: 12px;
}

/* 富文本内容样式 */
.rich-text-content {
  line-height: 1.8;
  word-break: break-word;
}

.rich-text-content p {
  margin-bottom: 8px;
}

.rich-text-content img {
  max-width: 100%;
  height: auto;
  display: block;
  margin: 12px 0;
  border-radius: 4px;
}

.rich-text-content h1,
.rich-text-content h2,
.rich-text-content h3 {
  margin-top: 16px;
  margin-bottom: 8px;
  font-weight: 600;
}

.rich-text-content h1 {
  font-size: 20px;
}

.rich-text-content h2 {
  font-size: 18px;
}

.rich-text-content h3 {
  font-size: 16px;
}

.rich-text-content ul,
.rich-text-content ol {
  margin-left: 20px;
  margin-bottom: 8px;
}

.rich-text-content blockquote {
  border-left: 4px solid #ddd;
  padding-left: 12px;
  margin: 8px 0;
  color: #666;
}

.rich-text-content code {
  background-color: #f5f5f5;
  padding: 2px 4px;
  border-radius: 3px;
  font-family: monospace;
}

.rich-text-content a {
  color: #1890ff;
  text-decoration: none;
}

.rich-text-content a:hover {
  text-decoration: underline;
}

/* ⭐ 打碼範圍摘要列（每個 class 只寫一條規則，避免重複 data-v 屬性導致白屏） */
.lt-scope-summary {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 4px;
}

.lt-scope-summary-info {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 12px;
  font-size: 12px;
  color: #595959;
}

.lt-scope-summary-icon {
  margin-right: 3px;
  color: #8c8c8c;
}

.lt-scope-summary-lbl {
  color: #8c8c8c;
}

.lt-scope-summary-btn {
  padding: 0;
  font-size: 12px;
}

.lt-scope-panel {
  margin-top: 8px;
  padding: 10px 14px;
  background: #f5f5f5;
  border-radius: 8px;
}

.lt-scope-panel-row {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin-bottom: 6px;
}

.lt-scope-panel-lbl {
  flex-shrink: 0;
  font-size: 12px;
  color: #8c8c8c;
  min-width: 68px;
  padding-top: 2px;
}

.lt-scope-panel-tags {
  display: flex;
  flex-wrap: wrap;
}

/* ⭐ 填入預設說明工具條 */
.lt-desc-toolbar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 8px;
}

.lt-desc-hint {
  font-size: 12px;
  color: #8c8c8c;
}

/* ⭐ 新建表單的打碼範圍區塊 */
.lt-scope-form {
  margin-bottom: 0;
  padding: 12px 16px;
  background: #fafafa;
  border: 1px solid #f0f0f0;
  border-radius: 6px;
}

/* ⭐ 打碼範圍彈窗 */
.lt-scope-title {
  font-weight: 600;
  color: #262626;
  font-size: 13px;
  margin-bottom: 8px;
}

.lt-scope-hint {
  font-weight: 400;
  color: #8c8c8c;
  font-size: 12px;
  margin-left: 4px;
}

.lt-scope-sub-title {
  font-weight: 600;
  color: #595959;
  font-size: 12px;
  margin-bottom: 6px;
}

.lt-scope-check-wrap {
  background: #fafafa;
  border: 1px solid #f0f0f0;
  border-radius: 6px;
  padding: 8px 12px;
}

.lt-scope-chk-row {
  padding: 4px 0;
  line-height: 1.4;
}

.lt-scope-machine-label {
  font-size: 11px;
  color: #8c8c8c;
  font-weight: 600;
  margin-bottom: 4px;
  letter-spacing: 0.5px;
}
</style>
