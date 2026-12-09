<script setup lang="ts">
import { Filter, Search, X } from 'lucide-vue-next';
import { useKanbanStore } from '@/stores/useKanbanStore';
import { useI18n } from '@/i18n';

const store = useKanbanStore();
const { t, typeLabel, priorityLabel } = useI18n();
</script>

<template>
    <section class="mx-auto max-w-[1600px] px-4 pt-4 sm:px-6">
        <div class="flex flex-col gap-2.5 rounded-lg border border-workbench-track-border bg-white p-3 lg:flex-row lg:items-center lg:justify-between">
            <!-- Search & Select Controls -->
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:flex lg:flex-1 lg:flex-wrap lg:items-center">
                <!-- Search Input -->
                <div class="relative sm:col-span-2 lg:w-72">
                    <Search class="pointer-events-none absolute top-1/2 left-2.5 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" />
                    <input
                        v-model="store.filters.search"
                        type="text"
                        :placeholder="t('filter.searchPlaceholder')"
                        class="w-full rounded-md border border-workbench-card-border bg-workbench-canvas py-1.5 pr-8 pl-8 text-xs text-slate-900 placeholder:text-slate-400 focus:border-workbench-ink focus:bg-white focus:outline-none"
                    />
                    <button
                        v-if="store.filters.search"
                        type="button"
                        @click="store.filters.search = ''"
                        class="absolute top-1/2 right-2 -translate-y-1/2 cursor-pointer text-slate-400 hover:text-slate-700"
                        :aria-label="t('filter.clearSearch')"
                    >
                        <X class="h-3.5 w-3.5" />
                    </button>
                </div>

                <!-- Type Filter -->
                <select
                    v-model="store.filters.type"
                    :aria-label="t('filter.typeAria')"
                    class="rounded-md border border-workbench-card-border bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 focus:border-workbench-ink focus:outline-none"
                >
                    <option value="all">{{ t('filter.typeAll') }}</option>
                    <option value="feature">{{ typeLabel('feature') }}</option>
                    <option value="bug">{{ typeLabel('bug') }}</option>
                    <option value="refactor">{{ typeLabel('refactor') }}</option>
                </select>

                <!-- Priority Filter -->
                <select
                    v-model="store.filters.priority"
                    :aria-label="t('filter.priorityAria')"
                    class="rounded-md border border-workbench-card-border bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 focus:border-workbench-ink focus:outline-none"
                >
                    <option value="all">{{ t('filter.priorityAll') }}</option>
                    <option value="urgent">{{ priorityLabel('urgent') }}</option>
                    <option value="high">{{ priorityLabel('high') }}</option>
                    <option value="medium">{{ priorityLabel('medium') }}</option>
                    <option value="low">{{ priorityLabel('low') }}</option>
                </select>

                <!-- Assignee Filter -->
                <select
                    v-model="store.filters.assigneeId"
                    :aria-label="t('filter.assigneeAria')"
                    class="rounded-md border border-workbench-card-border bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 focus:border-workbench-ink focus:outline-none"
                >
                    <option value="all">{{ t('filter.assigneeAll') }}</option>
                    <option v-for="member in store.members" :key="member.id" :value="String(member.id)">
                        {{ member.name }}
                    </option>
                    <option value="unassigned">{{ t('common.unassigned') }}</option>
                </select>

                <!-- Clear Filter Button -->
                <button
                    v-if="store.isFilterActive"
                    type="button"
                    @click="store.clearFilters()"
                    class="inline-flex cursor-pointer items-center justify-center gap-1 rounded-md border border-workbench-ink/30 bg-blue-50 px-2.5 py-1.5 text-xs font-semibold text-workbench-ink transition-colors hover:bg-blue-100"
                >
                    <X class="h-3.5 w-3.5" />
                    <span>{{ t('filter.clearFilter') }}</span>
                </button>
            </div>

            <!-- Right: Client-Side Filter Telemetry Meta -->
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-workbench-track pt-2 text-[11px] lg:justify-end lg:border-t-0 lg:pt-0">
                <span class="inline-flex items-center gap-1.5 font-mono text-slate-500">
                    <Filter class="h-3 w-3 text-slate-400" />
                    <span>
                        <strong class="font-semibold text-slate-800">{{ store.filteredIssuesCount }}</strong>
                        / {{ store.totalIssuesCount }} {{ t('filter.issuesUnit') }}
                    </span>
                    <span class="text-slate-300">|</span>
                    <span class="text-emerald-700">{{ t('filter.piniaGetter') }}</span>
                </span>
                <span
                    v-if="store.isFilterActive"
                    class="rounded border border-amber-200 bg-amber-50 px-2 py-0.5 text-[11px] font-medium text-amber-800"
                >
                    {{ t('filter.dragPaused') }}
                </span>
            </div>
        </div>
    </section>
</template>
