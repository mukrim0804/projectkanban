<script setup lang="ts">
import { computed } from 'vue';
import { Activity, ChevronDown, ChevronUp, Terminal } from 'lucide-vue-next';
import { useKanbanStore } from '@/stores/useKanbanStore';
import { useI18n } from '@/i18n';
import type { TelemetryEvent, TelemetryStatus } from '@/types/kanban';

const store = useKanbanStore();
const { t } = useI18n();

const latest = computed<TelemetryEvent | null>(() => store.latestTelemetry);

const resolveBadge = (entry: TelemetryEvent | null): string => {
    if (!entry) return t('telemetry.defaultBadge');
    return entry.badgeKey ? t(entry.badgeKey, entry.params ?? {}) : entry.badge;
};

const resolveText = (entry: TelemetryEvent | null): string => {
    if (!entry) return t('telemetry.defaultText');
    return entry.textKey ? t(entry.textKey, entry.params ?? {}) : entry.text;
};

const resolveDetail = (entry: TelemetryEvent | null): string => {
    if (!entry) return '';
    return entry.detailKey ? t(entry.detailKey, entry.params ?? {}) : entry.detail;
};

const badgeClasses = (status: TelemetryStatus | undefined): string => {
    switch (status) {
        case 'HYDRATED':
            return 'bg-blue-500/20 text-blue-200 border-blue-400/40';
        case 'SYNCED':
            return 'bg-emerald-500/20 text-emerald-200 border-emerald-400/40';
        case 'REBALANCED':
            return 'bg-violet-500/20 text-violet-200 border-violet-400/40';
        case 'WARNING':
            return 'bg-amber-500/20 text-amber-200 border-amber-400/40';
        case 'ROLLBACK':
            return 'bg-red-500/25 text-red-200 border-red-400/50';
        default:
            return 'bg-slate-700 text-slate-200 border-slate-600';
    }
};

const dotClasses = (status: TelemetryStatus | undefined): string => {
    switch (status) {
        case 'HYDRATED':
            return 'bg-blue-400';
        case 'SYNCED':
            return 'bg-emerald-400';
        case 'REBALANCED':
            return 'bg-violet-400';
        case 'WARNING':
            return 'bg-amber-400';
        case 'ROLLBACK':
            return 'bg-red-400';
        default:
            return 'bg-slate-400';
    }
};
</script>

<template>
    <footer class="fixed right-0 bottom-0 left-0 z-30 border-t border-slate-800 bg-slate-900 text-slate-200 shadow-lg">
        <!-- Expandable Proof Log Drawer -->
        <div
            v-if="store.telemetryExpanded"
            class="workbench-scroll max-h-56 overflow-y-auto border-b border-slate-800 bg-[#0B1120] px-4 py-2.5 sm:px-6"
        >
            <div class="mx-auto max-w-[1600px]">
                <div class="mb-2 flex items-center justify-between text-[11px] font-mono text-slate-400">
                    <span class="inline-flex items-center gap-1.5 font-semibold text-slate-300">
                        <Terminal class="h-3.5 w-3.5 text-blue-400" />
                        {{ t('telemetry.drawerTitle') }}
                    </span>
                    <span>{{ t('telemetry.eventsRecorded', { count: store.telemetryLogs.length }) }}</span>
                </div>
                <ul class="space-y-1.5 font-mono text-[11px]">
                    <li
                        v-for="entry in store.telemetryLogs"
                        :key="entry.id"
                        class="flex flex-col gap-1 rounded border border-slate-800/90 bg-slate-900/70 px-2.5 py-1.5 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="flex min-w-0 flex-wrap items-center gap-2">
                            <span class="text-slate-500">[{{ entry.time }}]</span>
                            <span
                                class="inline-flex items-center gap-1 rounded border px-1.5 py-0.5 text-[10px] font-semibold"
                                :class="badgeClasses(entry.status)"
                            >
                                {{ resolveBadge(entry) }}
                            </span>
                            <span class="truncate text-slate-100">{{ resolveText(entry) }}</span>
                        </div>
                        <span class="truncate text-[10px] text-slate-400 sm:max-w-md sm:text-right">
                            {{ resolveDetail(entry) }}
                        </span>
                    </li>
                </ul>
            </div>
        </div>

        <!-- Always-Visible Thin Telemetry Strip -->
        <div class="mx-auto flex max-w-[1600px] items-center justify-between gap-3 px-4 py-2 sm:px-6">
            <div class="flex min-w-0 flex-1 items-center gap-2.5 font-mono text-[11px]">
                <span class="inline-flex shrink-0 items-center gap-1.5">
                    <span
                        class="h-2 w-2 rounded-full"
                        :class="dotClasses(latest?.status)"
                    ></span>
                    <span
                        class="inline-flex items-center rounded border px-1.5 py-0.5 text-[10px] font-bold tracking-wide"
                        :class="badgeClasses(latest?.status)"
                    >
                        {{ resolveBadge(latest) }}
                    </span>
                </span>

                <span class="truncate text-slate-100">
                    {{ resolveText(latest) }}
                </span>
            </div>

            <button
                type="button"
                @click="store.telemetryExpanded = !store.telemetryExpanded"
                class="inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded border border-slate-700 bg-slate-800/80 px-2 py-1 font-mono text-[10px] font-semibold text-slate-200 transition-colors hover:border-slate-500 hover:bg-slate-700"
            >
                <Activity class="h-3 w-3 text-blue-400" />
                <span class="hidden sm:inline">{{ t('telemetry.proofLog') }}</span>
                <span>({{ store.telemetryLogs.length }})</span>
                <component :is="store.telemetryExpanded ? ChevronDown : ChevronUp" class="h-3 w-3" />
            </button>
        </div>
    </footer>
</template>
