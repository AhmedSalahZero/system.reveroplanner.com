<template>
  <Head :title="t('Loan Calculator')" />
  <AppLayout>

    <!-- ── PAGE HEADER — same pattern as every other page ───────────── -->
    <template #header>
      <div class="mrp-header-row loan-head">
        <div>
          <p class="mrp-header-eyebrow">{{ t('Tools') }}</p>
          <h1 class="mrp-header-title">{{ t('Loan Calculator') }}</h1>
          <p class="mrp-header-sub">
            {{ t('Day-count: Actual days / 360') }} &nbsp;·&nbsp; {{ t('All schedule types') }} &nbsp;·&nbsp;
            {{ t('CBE corridor changes') }} &nbsp;·&nbsp; {{ t('Excel export') }}
          </p>
        </div>

        <!-- Mode switcher tabs -->
        <div class="mrp-header-actions">
          <div class="flex flex-wrap gap-1 rounded-xl p-1" style="background:var(--mrp-surface-alt); border:1px solid var(--mrp-border);">
            <button
              v-for="mode in modes" :key="mode.value"
              @click="form.schedule_type = mode.value; result = null"
              class="px-4 py-2 rounded-lg text-sm font-semibold transition-all"
              :style="form.schedule_type === mode.value
                ? 'background:' + mode.color + '; color:#fff;'
                : 'color:var(--mrp-text-secondary);'">
              {{ t(mode.label) }}
            </button>
          </div>
        </div>
      </div>
    </template>

    <div class="loan-page" style="color:var(--loan-text);">
      <div>

        <div class="grid grid-cols-1 xl:grid-cols-4 gap-6">

          <!-- ══════════════════════════════════════════════════════════
               LEFT — Input Panel
          ══════════════════════════════════════════════════════════ -->
          <div class="xl:col-span-1 space-y-4">

            <!-- ── Basic Parameters ─────────────────────────────────── -->
            <div class="rounded-xl p-5" style="background:var(--loan-card); border:1px solid var(--loan-border);">
              <h2 class="section-title mb-4">{{ t('Loan Parameters') }}</h2>
              <div class="space-y-3">

                <div>
                  <label class="field-label">{{ t('Principal (EGP)') }}</label>
                  <input v-model.number="form.principal" type="number"
                    class="calc-input w-full" placeholder="1,000,000" />
                </div>

                <div>
                  <label class="field-label">{{ t('Annual Rate (%)') }}</label>
                  <div class="relative">
                    <input v-model.number="form.annual_rate" type="number" step="0.01"
                      class="calc-input w-full" placeholder="20" style="padding-right:2rem;" />
                    <span class="input-suffix-right">%</span>
                  </div>
                </div>

                <div>
                  <label class="field-label">{{ t('Term (total months)') }}</label>
                  <input v-model.number="form.term_months" type="number"
                    class="calc-input w-full" placeholder="36" />
                </div>

                <div>
                  <label class="field-label">{{ t('Disbursement Date') }}</label>
                  <input v-model="form.disbursement_date" type="date"
                    class="calc-input w-full" />
                </div>

                <!-- Installment Interval -->
                <div>
                  <label class="field-label">{{ t('Installment Interval') }}</label>
                  <select v-model="form.installment_interval" class="calc-input w-full">
                    <option value="monthly">{{ t('Monthly') }}</option>
                    <option value="quarterly">{{ t('Quarterly (every 3 months)') }}</option>
                    <option value="semi_annual">{{ t('Semi-Annual (every 6 months)') }}</option>
                  </select>
                  <p class="text-xs mt-1" style="color:var(--loan-accent);">
                    {{ derivedPeriods }} {{ t(derivedPeriods !== 1 ? 'periods' : 'period') }}
                    · {{ form.term_months }} {{ t('months') }} ÷ {{ intervalMonths }} {{ t('mo/period') }}
                  </p>
                </div>

                <!-- Payment Timing — not applicable for variable -->
                <div v-if="form.schedule_type !== 'variable'">
                  <label class="field-label">{{ t('Payment Timing') }}</label>
                  <select v-model="form.payment_timing" class="calc-input w-full">
                    <option value="end">{{ t('End of Period (Arrears)') }}</option>
                    <option value="begin">{{ t('Beginning of Period (Advance)') }}</option>
                  </select>
                </div>

                <!-- Schedule Type (hidden — controlled by tabs) -->
                <div v-if="!modeValues.includes(form.schedule_type)">
                  <label class="field-label">{{ t('Schedule Type') }}</label>
                  <select v-model="form.schedule_type" class="calc-input w-full">
                    <option value="normal">{{ t('Normal (Annuity / Flat Rate)') }}</option>
                    <option value="variable">{{ t('Variable (Fixed Principal + Actual Interest)') }}</option>
                    <option value="step_up">{{ t('Step-Up') }}</option>
                    <option value="step_down">{{ t('Step-Down') }}</option>
                    <option value="grace_no_cap">{{ t('Grace — Interest Paid (No Cap)') }}</option>
                    <option value="grace_cap">{{ t('Grace — Interest Capitalised') }}</option>
                    <option value="step_up_grace">{{ t('Step-Up + Grace (Capitalised)') }}</option>
                    <option value="step_down_grace">{{ t('Step-Down + Grace (Capitalised)') }}</option>
                    <option value="step_up_grace_no_cap">{{ t('Step-Up + Grace (Interest Paid)') }}</option>
                    <option value="step_down_grace_no_cap">{{ t('Step-Down + Grace (Interest Paid)') }}</option>
                  </select>
                </div>

                <!-- Grace Period -->
                <div v-if="hasGrace">
                  <label class="field-label">
                    {{ t('Grace Period (months)') }}
                    <span style="color:var(--loan-muted-2); font-weight:400;">— {{ t('multiple of :n', { n: intervalMonths }) }}</span>
                  </label>
                  <input v-model.number="form.grace_months" type="number" min="0"
                    :step="intervalMonths" class="calc-input w-full" placeholder="6" />
                </div>
              </div>
            </div>

            <!-- ── Variable Schedule Info ──────────────────────────── -->
            <div v-if="form.schedule_type === 'variable'"
              class="rounded-xl p-4"
              style="background:var(--loan-card); border:1px solid rgba(34,211,238,0.25);">
              <p class="text-xs font-bold uppercase tracking-widest mb-2" style="color:var(--loan-accent);">
                {{ t('Variable Schedule Logic') }}
              </p>
              <div class="space-y-1.5 text-xs" style="color:var(--loan-muted);">
                <p>
                  <span style="color:var(--loan-text); font-weight:600;">{{ t('Principal per period') }}</span>
                  = {{ t('Total Principal ÷ :n amort. periods', { n: derivedPeriods - gracePeriods }) }}
                </p>
                <p>
                  <span style="color:var(--loan-text); font-weight:600;">{{ t('Interest per period') }}</span>
                  = {{ t('Opening Balance × (Rate × Actual Days / 360)') }}
                </p>
                <p>
                  <span style="color:var(--loan-text); font-weight:600;">{{ t('Installment') }}</span>
                  = {{ t('Fixed Principal + Actual Interest') }}
                </p>
                <p class="pt-1" style="color:var(--loan-amber);">
                  ⚡ {{ t('CBE corridor changes affect only the interest — principal per period stays fixed.') }}
                </p>
                <div v-if="form.principal > 0 && derivedPeriods > gracePeriods"
                  class="mt-2 p-2 rounded-lg" style="background:rgba(34,211,238,0.1);">
                  <p style="color:var(--loan-accent); font-weight:700;">
                    {{ t('Fixed principal / period:') }}
                    {{ fmtNum(form.principal / (derivedPeriods - gracePeriods)) }}
                  </p>
                </div>
              </div>

              <!-- Grace for variable -->
              <div class="mt-3">
                <label class="field-label">{{ t('Grace Period (months)') }}</label>
                <input v-model.number="form.grace_months" type="number" min="0"
                  :step="intervalMonths" class="calc-input w-full" placeholder="0" />
                <p class="text-xs mt-1" style="color:var(--loan-muted);">
                  {{ t('During grace: interest only paid, principal deferred.') }}
                </p>
              </div>
            </div>

            <!-- ── Step Parameters ──────────────────────────────────── -->
            <div v-if="hasSteps" class="rounded-xl p-5"
              style="background:var(--loan-card-alt); border:1px solid var(--loan-border);">
              <h2 class="section-title mb-2">{{ t('Step Parameters') }}</h2>
              <p class="text-xs mb-3" style="color:var(--loan-muted-2); line-height:1.5;">
                {{ t('The installment amount steps up or down by a fixed % at each interval. Interest rate stays constant.') }}
              </p>
              <div class="space-y-3">
                <div>
                  <label class="field-label">{{ t('Step %') }} <span style="color:var(--loan-muted-2); font-weight:400;">({{ t('per step') }})</span></label>
                  <div class="relative">
                    <input v-model.number="form.step_pct" type="number"
                      step="0.5" min="0" max="50"
                      class="calc-input w-full" placeholder="5" style="padding-right:2rem;"/>
                    <span class="input-suffix-right">%</span>
                  </div>
                </div>
                <div>
                  <label class="field-label">{{ t('Step Interval') }}</label>
                  <select v-model="form.step_interval" class="calc-input w-full">
                    <option value="quarterly">{{ t('Every 3 months (Quarterly)') }}</option>
                    <option value="semi_annual">{{ t('Every 6 months (Semi-Annual)') }}</option>
                    <option value="annual">{{ t('Every 12 months (Annual)') }}</option>
                  </select>
                </div>
                <!-- Step group preview -->
                <div v-if="form.step_pct > 0 && form.term_months > 0">
                  <p class="text-xs mb-1" style="color:var(--loan-muted-3);">{{ t('Installment groups:') }}</p>
                  <div class="space-y-1 max-h-36 overflow-y-auto">
                    <div v-for="(g, i) in stepGroupPreview" :key="i"
                      class="flex justify-between text-xs px-2 py-1 rounded"
                      :style="i === 0
                        ? 'background:rgba(59,130,246,0.15); color:var(--loan-blue-light);'
                        : 'background:rgba(255,255,255,0.04); color:var(--loan-muted);'">
                      <span>{{ t('Group :n', { n: i + 1 }) }} ({{ t('p.') }} {{ g.from }}–{{ g.to }})</span>
                      <span class="font-semibold">× {{ g.multiplier.toFixed(4) }}</span>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- ── CBE Corridor Changes ─────────────────────────────── -->
            <div class="rounded-xl p-5" style="background:var(--loan-card); border:1px solid var(--loan-border);">
              <div class="flex items-center justify-between mb-3">
                <h2 class="section-title">{{ t('CBE Corridor Changes') }}</h2>
                <button @click="addCorridorChange"
                  class="text-xs px-2.5 py-1 rounded-lg font-semibold"
                  style="background:var(--loan-blue-strong); color:#fff;">+ {{ t('Add') }}</button>
              </div>
              <p v-if="form.corridor_changes.length === 0" class="text-xs" style="color:var(--loan-muted-3);">
                {{ t('No changes — base rate applies throughout.') }}
              </p>
              <div v-for="(change, i) in form.corridor_changes" :key="i"
                class="rounded-lg p-3 mb-2" style="background:var(--loan-input); border:1px solid var(--loan-border);">
                <div class="flex justify-between mb-2">
                  <span class="text-xs" style="color:var(--loan-muted-2);">{{ t('Change :n', { n: i + 1 }) }}</span>
                  <button @click="removeCorridorChange(i)" class="text-xs" style="color:var(--loan-red);">✕</button>
                </div>
                <div class="grid grid-cols-3 gap-2">
                  <div class="col-span-3">
                    <label class="field-label-xs">{{ t('Effective Date') }}</label>
                    <input v-model="change.date" type="date" class="calc-input-sm w-full" />
                  </div>
                  <div>
                    <label class="field-label-xs">{{ t('Corridor (%)') }}</label>
                    <input v-model.number="change.corridor_rate" type="number" step="0.25" class="calc-input-sm w-full" />
                  </div>
                  <div>
                    <label class="field-label-xs">{{ t('Margin (%)') }}</label>
                    <input v-model.number="change.margin" type="number" step="0.01" class="calc-input-sm w-full" />
                  </div>
                  <div>
                    <label class="field-label-xs">{{ t('Net Rate') }}</label>
                    <div class="calc-input-sm w-full font-bold" style="color:var(--loan-accent); cursor:default;">
                      {{ ((change.corridor_rate || 0) + (change.margin || 0)).toFixed(2) }}%
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- ── Actions ──────────────────────────────────────────── -->
            <button @click="calculate" :disabled="loading"
              class="w-full py-3 rounded-xl font-bold text-white transition disabled:opacity-50"
              style="background:var(--loan-blue-strong);">
              {{ loading ? t('Calculating…') : t('Calculate Schedule') }}
            </button>

            <button v-if="result" @click="exportExcel" :disabled="exporting"
              class="w-full py-3 rounded-xl font-semibold text-white transition disabled:opacity-50 flex items-center justify-center gap-2"
              style="background:var(--loan-green-strong);">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
              </svg>
              {{ exporting ? t('Preparing…') : '📥 ' + t('Export to Excel') }}
            </button>

            <div v-if="error" class="rounded-xl px-4 py-3 text-sm"
              style="background:rgba(239,68,68,0.1); border:1px solid rgba(239,68,68,0.3); color:var(--loan-red);">
              {{ error }}
            </div>

          </div>

          <!-- ══════════════════════════════════════════════════════════
               RIGHT — Results
          ══════════════════════════════════════════════════════════ -->
          <div class="xl:col-span-3 space-y-4">

            <!-- Summary cards -->
            <div v-if="result" class="grid grid-cols-2 md:grid-cols-4 gap-3">
              <div class="summary-card">
                <div class="summary-label">{{ t('Principal') }}</div>
                <div class="summary-value" style="color:var(--loan-blue);">{{ fmt(result.summary.original_principal) }}</div>
              </div>
              <div class="summary-card">
                <div class="summary-label">
                  {{ result.params.is_variable ? t('Principal / Period') : (result.params.is_stepped ? t('Base PMT (Grp 1)') : t('PMT')) }}
                  <span class="text-xs font-normal" style="color:var(--loan-blue);">({{ tv(result.params.installment_interval) }})</span>
                </div>
                <div class="summary-value" style="color:var(--loan-green);">{{ fmt(result.params.pmt_base) }}</div>
              </div>
              <div class="summary-card">
                <div class="summary-label">{{ t('Total Interest') }}</div>
                <div class="summary-value" style="color:var(--loan-amber);">{{ fmt(result.summary.total_interest) }}</div>
              </div>
              <div class="summary-card">
                <div class="summary-label">{{ t('Total Paid') }}</div>
                <div class="summary-value" style="color:var(--loan-purple);">{{ fmt(result.summary.total_installments) }}</div>
              </div>
            </div>

            <!-- Meta strip -->
            <div v-if="result" class="rounded-xl px-4 py-3 text-xs flex flex-wrap gap-x-4 gap-y-1"
              style="background:var(--loan-bg); border:1px solid var(--loan-border); color:var(--loan-muted-2);">
              <span><span style="color:var(--loan-accent);">{{ t('Basis') }}:</span> {{ result.params.day_count_basis }}</span>
              <span><span style="color:var(--loan-accent);">{{ t('Interval') }}:</span> {{ tv(result.params.installment_interval) }} ({{ result.params.months_per_period }} {{ t('mo/period') }})</span>
              <span><span style="color:var(--loan-accent);">{{ t('Periods') }}:</span> {{ result.params.total_periods }}</span>
              <span><span style="color:var(--loan-accent);">{{ t('Grace') }}:</span> {{ result.params.grace_periods }} {{ t('periods') }}</span>
              <span v-if="!result.params.is_variable"><span style="color:var(--loan-accent);">{{ t('Timing') }}:</span> {{ tv(result.params.payment_timing) }}</span>
              <span><span style="color:var(--loan-accent);">{{ t('Type') }}:</span> {{ tv(result.params.schedule_type) }}</span>
              <span v-if="result.params.is_variable" style="color:var(--loan-accent); font-weight:700;">
                ↳ {{ t('Variable: fixed principal') }} {{ fmt(result.params.principal_per_period) }} / {{ t('period') }} · {{ t('interest varies by actual days & rate') }}
              </span>
              <span v-if="result.params.is_stepped" style="color:var(--loan-green); font-weight:700;">
                ↳ {{ t('Step') }}: {{ (result.params.step_pct * 100).toFixed(1) }}%
                {{ t('every') }} {{ result.params.step_interval_periods }} {{ t('period(s)') }}
                · {{ t('Base PMT') }} = {{ fmt(result.params.pmt_base) }}
              </span>
              <span v-if="isExpanded" style="color:var(--loan-orange); font-weight:700;">
                ↳ {{ t('Expanded: accrual rows shown between payment rows') }}
              </span>
            </div>

            <!-- ── SCHEDULE TABLE ─────────────────────────────────────── -->
            <div v-if="result" class="rounded-xl overflow-hidden" style="background:var(--loan-bg); border:1px solid var(--loan-border);">

              <!-- Table header bar with export button -->
              <div class="flex items-center justify-between px-4 py-2.5" style="background:var(--loan-table-bar); border-bottom:1px solid var(--loan-border);">
                <div class="flex items-center gap-2">
                  <span class="text-xs font-bold uppercase tracking-widest" style="color:var(--loan-table-bar-text);">{{ t('Amortisation Schedule') }}</span>
                  <span class="text-xs px-2 py-0.5 rounded-full font-semibold" style="background:rgba(34,211,238,0.1); color:var(--loan-table-bar-text); border:1px solid rgba(34,211,238,0.2);">
                    {{ result.schedule.length }} {{ t('rows') }}
                  </span>
                </div>
                <button @click="exportExcel" :disabled="exporting"
                  class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition-all disabled:opacity-50"
                  style="background:var(--loan-green-strong); border:1px solid rgba(16,185,129,0.35); color:#6ee7b7;">
                  <svg v-if="!exporting" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                  </svg>
                  <svg v-else class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"/>
                  </svg>
                  {{ exporting ? t('Preparing…') : t('Export to Excel') }}
                </button>
              </div>

              <div class="overflow-x-auto">
                <table class="w-full text-xs" style="min-width:max-content;">
                  <thead>
                    <tr style="background:var(--loan-table-bar); border-bottom:3px solid var(--mrp-table-head-border);">
                      <th class="th">#</th>
                      <th class="th">{{ t('Date') }}</th>
                      <th class="th text-right">{{ t('Days') }}</th>
                      <th class="th text-right">{{ t('Annual Rate') }}</th>
                      <th class="th text-right">{{ t('Opening Balance') }}</th>

                      <!-- Monthly non-expanded: single Interest column -->
                      <template v-if="!isExpanded">
                        <th class="th text-right">{{ t('Interest') }}</th>
                      </template>
                      <!-- Expanded quarterly/semi-annual: two columns -->
                      <template v-else>
                        <th class="th text-right">{{ t('Monthly Interest') }}</th>
                        <th class="th text-right">{{ t('Interest Payment') }}</th>
                      </template>

                      <th class="th text-right">{{ t('Principal') }}</th>
                      <th class="th text-right">{{ t('Installment') }}</th>
                      <th class="th text-right">{{ t('Closing Balance') }}</th>
                      <th class="th">{{ t('Note') }}</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(row, idx) in result.schedule" :key="idx"
                      :class="rowClass(row)"
                      style="border-bottom:1px solid var(--loan-border-input);">

                      <td class="td" style="color:var(--loan-muted-3);">
                        <span v-if="row.row_type === 'disbursement'" style="color:var(--loan-blue); font-weight:700;">D</span>
                        <span v-else>{{ row.month_num }}</span>
                      </td>
                      <td class="td font-medium">{{ periodLabel(row.period_label) }}</td>
                      <td class="td text-right" style="color:var(--loan-muted-3);">{{ row.days_in_period || '—' }}</td>
                      <td class="td text-right" style="color:var(--loan-blue-light);">
                        {{ row.row_type === 'disbursement' ? '—' : row.annual_rate }}
                      </td>
                      <td class="td text-right">{{ fmt(row.opening_balance) }}</td>

                      <!-- Monthly interest -->
                      <template v-if="!isExpanded">
                        <td class="td text-right" style="color:var(--loan-amber-light);">
                          {{ row.row_type === 'disbursement' ? '—' : fmt(row.interest) }}
                        </td>
                      </template>

                      <!-- Expanded: accrued + payment -->
                      <template v-else>
                        <td class="td text-right"
                          :style="row.row_type === 'accrual' ? 'color:var(--loan-orange);' : 'color:var(--loan-muted-3);'">
                          {{ row.row_type === 'disbursement' ? '—' : fmt(row.monthly_interest) }}
                        </td>
                        <td class="td text-right" style="color:var(--loan-amber-light);">
                          {{ (row.row_type === 'payment' && !row.is_grace) ? fmt(row.interest_payment) : (row.row_type === 'disbursement' ? '—' : '0.00') }}
                        </td>
                      </template>

                      <td class="td text-right" style="color:var(--loan-green-light);">
                        {{ row.row_type === 'disbursement' ? '—' : fmt(row.principal) }}
                      </td>
                      <td class="td text-right font-semibold"
                        :style="row.row_type === 'disbursement' ? 'color:var(--loan-blue-light);' : (row.is_adjusted ? 'color:var(--loan-amber);' : '')">
                        {{ row.row_type === 'disbursement' ? fmt(row.disbursement) : fmt(row.installment) }}
                      </td>
                      <td class="td text-right"
                        :style="row.closing_balance < 1 && row.closing_balance >= 0 ? 'color:var(--loan-green); font-weight:700;' : ''">
                        {{ fmt(row.closing_balance) }}
                      </td>
                      <td class="td" :style="noteStyle(row)">{{ noteLabel(row.note) }}</td>
                    </tr>
                  </tbody>
                  <tfoot>
                    <tr style="background:var(--loan-table-bar); border-top:2px solid var(--loan-border); font-weight:700; font-size:0.75rem;">
                      <td class="td" colspan="4" style="color:var(--loan-table-bar-text); font-weight:700;">{{ t('TOTALS') }}</td>
                      <td class="td"></td>
                      <template v-if="!isExpanded">
                        <td class="td text-right" style="color:var(--loan-amber-light);">{{ fmt(result.summary.total_interest) }}</td>
                      </template>
                      <template v-else>
                        <td class="td text-right" style="color:var(--loan-amber-light);">{{ fmt(result.summary.total_interest) }}</td>
                        <td class="td"></td>
                      </template>
                      <td class="td text-right" style="color:var(--loan-green-light);">{{ fmt(result.summary.total_principal_paid) }}</td>
                      <td class="td text-right" style="color:var(--loan-table-bar-text); font-weight:700;">{{ fmt(result.summary.total_installments) }}</td>
                      <td class="td"></td>
                      <td class="td"></td>
                    </tr>
                  </tfoot>
                </table>
              </div>
            </div>

            <!-- Empty state -->
            <div v-if="!result && !loading"
              class="rounded-xl p-16 text-center"
              style="background:var(--loan-card); border:1px solid var(--loan-border);">
              <div class="text-5xl mb-4">📊</div>
              <p style="color:var(--loan-muted);">{{ t('Select a schedule type and click “Calculate Schedule”') }}</p>
              <p class="text-sm mt-2" style="color:var(--loan-muted-3);">{{ t('The full amortisation table will appear here') }}</p>

              <!-- Quick type reference -->
              <div class="mt-8 grid grid-cols-2 md:grid-cols-4 gap-3 text-left max-w-2xl mx-auto">
                <button v-for="card in typeReference" :key="card.value" type="button"
                  class="block w-full text-start rounded-lg p-3 cursor-pointer transition-all"
                  :style="`background:var(--loan-input); border:1px solid var(--loan-border-input); border-top:4px solid ${card.color};`"
                  @click="form.schedule_type = card.value; result = null">
                  <span class="block text-xs font-bold mb-1" :style="`color:${card.color};`">{{ t(card.label) }}</span>
                  <span class="block text-xs" style="color:var(--loan-muted-3);">{{ t(card.desc) }}</span>
                </button>
              </div>
            </div>

          </div>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import axios from 'axios'
import { useTranslate } from '@/composables/useTranslate'
import { problemText } from '@/Utils/serverProblem'
import { loanNote } from '@/Utils/loanTypes'

const { t, locale } = useTranslate()

// ── Quick mode tabs ──────────────────────────────────────────────────
const modes = [
  { value: 'normal',   label: 'Annuity',   color: '#1d4ed8' },
  { value: 'variable', label: 'Variable',  color: '#0e7490' },
  { value: 'step_up',  label: 'Step-Up',   color: '#065f46' },
  { value: 'step_down',label: 'Step-Down', color: '#7c3aed' },
  { value: 'grace_cap',label: 'Grace',     color: '#92400e' },
]
const modeValues = modes.map(m => m.value)

// ── Type reference cards (empty state) ──────────────────────────────
const typeReference = [
  { value: 'normal',       label: 'Annuity',             color: '#1d4ed8', desc: 'Fixed installment, PMT solved' },
  { value: 'variable',     label: 'Variable',            color: '#0e7490', desc: 'Fixed principal + actual interest' },
  { value: 'step_up',      label: 'Step-Up',             color: '#047857', desc: 'Installment grows each interval' },
  { value: 'step_down',    label: 'Step-Down',           color: '#7c3aed', desc: 'Installment shrinks each interval' },
  { value: 'grace_no_cap', label: 'Grace (No Cap)',      color: '#b45309', desc: 'Interest paid, principal deferred' },
  { value: 'grace_cap',    label: 'Grace (Capitalised)', color: '#c2410c', desc: 'Interest added to balance' },
  { value: 'step_up_grace',   label: 'Step-Up + Grace', color: '#15803d', desc: 'Grace then stepped-up PMT' },
  { value: 'step_down_grace', label: 'Step-Down + Grace',color: '#be185d', desc: 'Grace then stepped-down PMT' },
  { value: 'step_up_grace_no_cap',   label: 'Step-Up + Grace (Paid)',   color: '#0f766e', desc: 'Interest paid in grace, then stepped-up PMT' },
  { value: 'step_down_grace_no_cap', label: 'Step-Down + Grace (Paid)', color: '#a21caf', desc: 'Interest paid in grace, then stepped-down PMT' },
]

// ── Form State ───────────────────────────────────────────────────────
const form = ref({
  principal:            1000000,
  annual_rate:          20,
  term_months:          36,
  disbursement_date:    '2026-01-01',
  payment_timing:       'end',
  installment_interval: 'monthly',
  schedule_type:        'normal',
  grace_months:         0,
  step_pct:             5,
  step_interval:        'annual',
  corridor_changes:     [],
})

const result    = ref(null)
const loading   = ref(false)
const exporting = ref(false)
const error     = ref(null)

// ── Derived ──────────────────────────────────────────────────────────
const INTERVAL_MONTHS = { monthly: 1, quarterly: 3, semi_annual: 6 }

const intervalMonths = computed(() => INTERVAL_MONTHS[form.value.installment_interval] || 1)
const derivedPeriods = computed(() => Math.ceil(form.value.term_months / intervalMonths.value))
const isExpanded     = computed(() => result.value?.params?.is_expanded === true)

const gracePeriods   = computed(() =>
  Math.floor((form.value.grace_months || 0) / intervalMonths.value)
)

const hasGrace = computed(() =>
  ['grace_no_cap','grace_cap','step_up_grace','step_down_grace','step_up_grace_no_cap','step_down_grace_no_cap'].includes(form.value.schedule_type)
)
const hasSteps = computed(() =>
  ['step_up','step_down','step_up_grace','step_down_grace','step_up_grace_no_cap','step_down_grace_no_cap'].includes(form.value.schedule_type)
)

// Step group preview
const stepGroupPreview = computed(() => {
  if (!hasSteps.value || !form.value.step_pct || !form.value.term_months) return []
  const STEP_INTERVAL_MONTHS = { quarterly: 3, semi_annual: 6, annual: 12 }
  const stepIntervalMonths   = STEP_INTERVAL_MONTHS[form.value.step_interval] || 12
  const mpp                  = intervalMonths.value
  const stepIntervalPeriods  = Math.max(1, Math.round(stepIntervalMonths / mpp))
  const grace                = gracePeriods.value
  const amort                = derivedPeriods.value - grace
  const isUp                 = ['step_up','step_up_grace','step_up_grace_no_cap'].includes(form.value.schedule_type)
  const pct                  = form.value.step_pct / 100

  const groups = []
  let i = 0
  while (i < amort) {
    const groupIdx   = Math.floor(i / stepIntervalPeriods)
    const multiplier = Math.pow(1 + (isUp ? 1 : -1) * pct, groupIdx)
    const from       = grace + i + 1
    const to         = Math.min(grace + i + stepIntervalPeriods, derivedPeriods.value)
    groups.push({ from, to, multiplier })
    i += stepIntervalPeriods
  }
  return groups
})

// ── Corridor Changes ─────────────────────────────────────────────────
function addCorridorChange()     { form.value.corridor_changes.push({ date: '', corridor_rate: 0, margin: 0 }) }
function removeCorridorChange(i) { form.value.corridor_changes.splice(i, 1) }

// ── Payload ──────────────────────────────────────────────────────────
function buildPayload() {
  const p = { ...form.value }
  if (!hasGrace.value && form.value.schedule_type !== 'variable') p.grace_months = 0
  if (!hasSteps.value) { p.step_pct = 0; p.step_interval = 'annual' }
  if (form.value.schedule_type === 'variable') p.payment_timing = 'end' // variable always end
  return p
}

// ── Calculate ────────────────────────────────────────────────────────
async function calculate() {
  loading.value = true
  error.value   = null
  result.value  = null

  try {
    const res = await axios.post('/loan-engine/calculate', buildPayload())
    if (res.data.success) {
      result.value = res.data.data
    } else {
      error.value = res.data.error || t('Calculation failed')
    }
  } catch (e) {
    error.value = problemText(e, t)
  } finally {
    loading.value = false
  }
}

// ── Export ───────────────────────────────────────────────────────────
// the export asks for a file, so the server's explanation also arrives as one
async function exportError(e) {
  let data = {}
  try {
    data = JSON.parse(await e.response.data.text())
  } catch { /* no explanation sent */ }
  return problemText(e.response ? { response: { status: e.response.status, data } } : e, t)
}

async function exportExcel() {
  exporting.value = true
  error.value     = null
  try {
    const res = await axios.post('/loan-engine/export', buildPayload(), { responseType: 'blob' })
    const blob = new Blob([res.data], {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    })
    const url  = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href  = url
    const cd   = res.headers['content-disposition'] || ''
    const m    = cd.match(/filename="?([^"]+)"?/)
    link.download = m ? m[1] : 'LoanSchedule.xlsx'
    document.body.appendChild(link)
    link.click()
    document.body.removeChild(link)
    URL.revokeObjectURL(url)
  } catch (e) {
    error.value = t('Export failed') + ': ' + (await exportError(e))
  } finally {
    exporting.value = false
  }
}

// ── Row Styling ───────────────────────────────────────────────────────
function rowClass(row) {
  if (row.row_type === 'disbursement') return 'disbursement-row'
  if (row.row_type === 'accrual')      return 'accrual-row'
  if (row.is_grace)                    return 'grace-row'
  if (row.is_last)                     return 'last-row'
  return 'normal-row'
}

function noteStyle(row) {
  if (row.row_type === 'disbursement') return 'color:var(--loan-blue); font-weight:600;'
  if (row.row_type === 'accrual')      return 'color:var(--loan-orange); font-style:italic;'
  if (row.is_grace)                    return 'color:var(--loan-amber);'
  if (row.is_adjusted)                 return 'color:var(--loan-orange);'
  return 'color:var(--loan-muted-3);'
}

// ── Words that come back from the server in English ──────────────────
// (notes, month labels and the few parameter values shown in the summary strip)
const ARABIC_MONTHS = { Jan: 'يناير', Feb: 'فبراير', Mar: 'مارس', Apr: 'أبريل', May: 'مايو', Jun: 'يونيو', Jul: 'يوليو', Aug: 'أغسطس', Sep: 'سبتمبر', Oct: 'أكتوبر', Nov: 'نوفمبر', Dec: 'ديسمبر' }

function periodLabel(label) {
  if (!label || locale.value !== 'ar') return label
  return String(label)
    .replace(/\b(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\b/g, (m) => ARABIC_MONTHS[m])
    .replace('(Disbursement)', '(' + t('Disbursement') + ')')
}

const noteLabel = (note) => loanNote(note, t)

// a stored value such as 'monthly', 'end' or 'grace_cap' shown in the summary strip
const VALUE_LABELS = {
  monthly: 'Monthly', quarterly: 'Quarterly', semi_annual: 'Semi-Annual', annual: 'Annual',
  end: 'End of Period', begin: 'Beginning of Period',
  normal: 'Annuity', variable: 'Variable', step_up: 'Step-Up', step_down: 'Step-Down',
  grace_no_cap: 'Grace (No Cap)', grace_cap: 'Grace (Capitalised)',
  step_up_grace: 'Step-Up + Grace', step_down_grace: 'Step-Down + Grace',
  step_up_grace_no_cap: 'Step-Up + Grace (Paid)', step_down_grace_no_cap: 'Step-Down + Grace (Paid)',
}
function tv(value) {
  return VALUE_LABELS[value] ? t(VALUE_LABELS[value]) : value
}

// ── Formatter ─────────────────────────────────────────────────────────
function fmt(val) {
  if (val === null || val === undefined) return '—'
  return Number(val).toLocaleString('en-EG', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}
function fmtNum(val) {
  return Number(val).toLocaleString('en-EG', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}
</script>

<style scoped>
/* on a phone the schedule types go on their own lines instead of being cut off */
@media (max-width: 768px) {
  .loan-head { flex-wrap: wrap; }
  .loan-head > div { min-width: 0; max-width: 100%; }
}
/* ══════════════════════════════════════════════════════════════════
   Theme variables — remapped from vero-property's own hardcoded
   --loan-* hex values to Magic ReveroPlanner's --mrp-* design tokens,
   so this tool inherits the app's navy/teal/gold palette (and any
   future recolor) automatically instead of carrying its own
   disconnected color scheme. None of the 700+ lines of template
   below this needed to change — they all reference var(--loan-*),
   so remapping the definitions here is enough.

   Selector direction also flipped: vero-property is dark-by-default
   with a [data-theme="light"] override; this app is light-by-default
   with a [data-theme="dark"] override (see app.css) — so the base
   .loan-page block below is now the LIGHT values, dark is the
   override, matching every other page in Magic ReveroPlanner.

   modes[] / typeReference[] in <script> (the tab colors and the
   empty-state legend colors) are deliberately left as plain literal
   hex, unchanged from vero-property — a small, self-contained
   categorical color-coding scheme meant to stay the same across both
   themes, like a chart legend.
══════════════════════════════════════════════════════════════════ */
.loan-page {
  --loan-bg:            var(--mrp-bg);
  --loan-card:          var(--mrp-surface);
  --loan-card-alt:      var(--mrp-surface-alt);
  --loan-border:        var(--mrp-border);
  --loan-input:         var(--mrp-surface);
  --loan-input-deep:    var(--mrp-surface-alt);
  --loan-table-bar:     var(--mrp-table-head-bg);
  --loan-border-input:  var(--mrp-border-input);

  --loan-text:          var(--mrp-text-primary);
  --loan-text-soft:     var(--mrp-text-secondary);
  --loan-text-strong:   var(--mrp-text-primary);
  --loan-muted:         var(--mrp-text-muted);
  --loan-muted-2:       var(--mrp-text-muted);
  --loan-muted-3:       var(--mrp-text-muted);

  --loan-accent:        var(--mrp-primary);
  --loan-table-bar-text: var(--mrp-table-head-text);
  --loan-blue:          var(--mrp-blue);
  --loan-blue-light:    var(--mrp-blue-light);
  --loan-blue-strong:   var(--mrp-blue-dark);
  --loan-green:         var(--mrp-success);
  --loan-green-light:   var(--mrp-success);
  --loan-green-strong:  var(--mrp-success);
  --loan-amber:         var(--mrp-warning);
  --loan-amber-light:   var(--mrp-warning);
  --loan-orange:        var(--mrp-gold);
  --loan-red:           var(--mrp-danger);
  --loan-purple:        var(--mrp-gold);
}

[data-theme="dark"] .loan-page {
  /* All the same tokens — the values themselves already flip via
     app.css's [data-theme="dark"] block, so nothing below needs a
     different mapping than the block above. This selector exists
     only so the intent reads clearly next to app.css's own pattern. */
}

/* ── Labels ─────────────────────────────────────────────────────────── */
.section-title {
  font-size: 0.65rem; font-weight: 700;
  text-transform: uppercase; letter-spacing: 0.1em;
  color: var(--loan-accent);
}
.field-label {
  display: block; font-size: 0.68rem; font-weight: 600;
  text-transform: uppercase; letter-spacing: 0.07em;
  color: var(--loan-muted); margin-bottom: 0.3rem;
}
.field-label-xs {
  display: block; font-size: 0.62rem; font-weight: 600;
  text-transform: uppercase; letter-spacing: 0.06em;
  color: var(--loan-muted-2); margin-bottom: 0.25rem;
}

/* ── Inputs ─────────────────────────────────────────────────────────── */
.calc-input {
  background: var(--loan-input);
  border: 1px solid var(--loan-border-input);
  color: var(--loan-text);
  border-radius: 0.45rem;
  padding: 0.45rem 0.7rem;
  font-size: 0.85rem;
  transition: border-color 0.15s;
}
.calc-input:focus {
  outline: none;
  border-color: var(--loan-accent);
  box-shadow: 0 0 0 2px rgba(34,211,238,0.12);
}
.calc-input::placeholder { color: var(--loan-border-input); }
select.calc-input option { background: var(--loan-input); color: var(--loan-text); }

.calc-input-sm {
  background: var(--loan-input-deep);
  border: 1px solid var(--loan-border-input);
  color: var(--loan-text);
  border-radius: 0.35rem;
  padding: 0.32rem 0.55rem;
  font-size: 0.78rem;
  transition: border-color 0.15s;
}
.calc-input-sm:focus {
  outline: none;
  border-color: var(--loan-accent);
}
.calc-input-sm option { background: var(--loan-input-deep); color: var(--loan-text); }

.input-suffix-right {
  position: absolute; right: 0.65rem; top: 50%; transform: translateY(-50%);
  font-size: 0.75rem; color: var(--loan-accent); font-weight: 700; pointer-events: none;
}

/* ── Summary cards ───────────────────────────────────────────────────── */
.summary-card {
  --sc: var(--mrp-accent-1);
  background: linear-gradient(145deg,
    color-mix(in srgb, var(--sc) 14%, var(--loan-card)),
    color-mix(in srgb, var(--sc) 3%, var(--loan-card)));
  border: 1px solid color-mix(in srgb, var(--sc) 28%, var(--loan-border));
  border-top: 5px solid var(--sc);
  border-radius: 0.75rem;
  padding: 1rem;
}
.summary-card:nth-child(4n+2) { --sc: var(--mrp-accent-2); }
.summary-card:nth-child(4n+3) { --sc: var(--mrp-accent-3); }
.summary-card:nth-child(4n)   { --sc: var(--mrp-accent-4); }
.summary-label { font-size: 0.68rem; color: var(--loan-text-strong); margin-bottom: 0.3rem; }
.summary-value { font-size: 1.1rem; font-weight: 700; }

/* ── Table ───────────────────────────────────────────────────────────── */
.th {
  padding: 0.6rem 0.75rem;
  font-size: 0.65rem; font-weight: 700;
  text-transform: uppercase; letter-spacing: 0.07em;
  color: var(--loan-table-bar-text); white-space: nowrap;
  text-align: left;
}
.td {
  padding: 0.35rem 0.75rem;
  font-size: 0.75rem;
  white-space: nowrap;
  color: var(--loan-text-soft);
}

/* ── Row types ────────────────────────────────────────────────────────── */
.disbursement-row { background: rgba(59,130,246,0.07) !important; }
.accrual-row      { background: rgba(251,146,60,0.05) !important; }
.grace-row        { background: rgba(234,179,8,0.07)  !important; }
.last-row         { background: rgba(16,185,129,0.06) !important; }
.normal-row:hover { background: rgba(255,255,255,0.02); }

/* ── Remove spinners ─────────────────────────────────────────────────── */
input[type="number"]::-webkit-inner-spin-button,
input[type="number"]::-webkit-outer-spin-button { -webkit-appearance: none; }
input[type="number"] { -moz-appearance: textfield; }

/* ── Date picker dark theme ──────────────────────────────────────────── */
input[type="date"]::-webkit-calendar-picker-indicator { filter: invert(0.5); }
</style>