<script setup lang="ts">
import { computed } from 'vue';
import type { Component } from 'vue';
import { AlertCircle, ArrowDown, ArrowUp, GripVertical, Minus } from 'lucide-vue-next';
import { useKanbanStore } from '@/stores/useKanbanStore';
import { useI18n } from '@/i18n';
import type { Issue } from '@/types/kanban';

const props = withDefaults(
    defineProps<{
        issue: Issue;
        dragDisabled?: boolean;
    }>(),
    {
        dragDisabled: false,
    }
);

const store = useKanbanStore();
const { t, typeLabel: formatTypeLabel, priorityLabel } = useI18n();

const typeBadgeClass = computed<string>(() => {
    switch (props.issue.type) {
        case 'bug':
            return 'bg-red-100 text-red-800 border-red-200';
        case 'feature':
            return 'bg-green-100 text-green-800 border-green-200';
        case 'refactor':
            return 'bg-amber-100 text-amber-800 border-amber-200';
        default:
            return 'bg-slate-100 text-slate-700 border-slate-200';
    }
});

const typeLabel = computed<string>(() => formatTypeLabel(props.issue.type));

interface PriorityDisplayMeta {
    label: string;
    cls: string;
    icon: Component;
}

const priorityMeta = computed<PriorityDisplayMeta>(() => {
    switch (props.issue.priority) {
        case 'urgent':
            return { label: priorityLabel('urgent'), cls: 'text-red-700 bg-red-50 border-red-200', icon: AlertCircle };
        case 'high':
            return { label: priorityLabel('high'), cls: 'text-orange-700 bg-orange-50 border-orange-200', icon: ArrowUp };
        case 'medium':
            return { label: priorityLabel('medium'), cls: 'text-workbench-ink bg-blue-50 border-blue-200', icon: Minus };
        default:
            return { label: priorityLabel('low'), cls: 'text-slate-600 bg-slate-100 border-slate-200', icon: ArrowDown };
    }
});

const isSyncing = computed<boolean>(() => store.syncingIssueIds.includes(props.issue.id));
const isRollbackFlash = computed<boolean>(() => store.rollbackFlashIssueId === props.issue.id);
const isSyncedFlash = computed<boolean>(() => store.syncedFlashIssueId === props.issue.id);
</script>

<template>
    <article
        @click="store.openEditDrawer(issue.id)"
        class="group relative select-none rounded-lg border border-workbench-card-border bg-white p-3 transition-all duration-150 hover:border-slate-400"
        :class="[
            dragDisabled ? 'cursor-pointer' : 'cursor-grab active:cursor-grabbing',
            isRollbackFlash ? 'kanban-rollback-flash' : '',
            isSyncedFlash ? 'kanban-synced-flash' : '',
        ]"
        :data-ticket-code="issue.ticket_code"
    >
        <!-- Top Meta Row: Ticket Code + Type Badge + Drag Handle -->
        <div class="mb-2 flex items-center justify-between gap-2">
            <div class="flex min-w-0 items-center gap-1.5">
                <span
                    v-if="!dragDisabled"
                    class="kanban-drag-handle -ml-1 inline-flex shrink-0 cursor-grab items-center rounded p-0.5 text-slate-300 transition-colors hover:bg-slate-100 hover:text-slate-500 active:cursor-grabbing"
                    :title="t('card.dragHandleTitle')"
                    @click.stop
                >
                    <GripVertical class="h-3.5 w-3.5" />
                </span>
                <span class="font-mono text-[11px] font-semibold tracking-tight text-slate-500">
                    {{ issue.ticket_code }}
                </span>
                <span
                    class="inline-flex items-center rounded border px-1.5 py-0.5 text-[10px] font-semibold leading-none"
                    :class="typeBadgeClass"
                >
                    {{ typeLabel }}
                </span>
            </div>

            <!-- Fractional Position Coordinate Readout -->
            <span
                class="shrink-0 rounded bg-workbench-canvas px-1.5 py-0.5 font-mono text-[10px] text-slate-400 ring-1 ring-workbench-track"
                :title="t('card.fractionalPosition', { position: issue.position })"
            >
                {{ isSyncing ? t('card.syncing') : `pos:${issue.position_display}` }}
            </span>
        </div>

        <!-- Title -->
        <h3 class="mb-2.5 text-[13px] font-semibold leading-snug text-slate-900 group-hover:text-workbench-ink">
            {{ issue.title }}
        </h3>

        <!-- Footer Meta: Priority + Assignee Avatar Badge -->
        <div class="flex items-center justify-between gap-2 border-t border-[#F1F3F6] pt-2">
            <span
                class="inline-flex items-center gap-1 rounded border px-1.5 py-0.5 text-[10px] font-semibold leading-none"
                :class="priorityMeta.cls"
            >
                <component :is="priorityMeta.icon" class="h-2.5 w-2.5" />
                {{ priorityMeta.label }}
            </span>

            <div class="flex items-center gap-1.5">
                <template v-if="issue.assignee">
                    <span class="hidden max-w-25 truncate text-[11px] text-slate-500 sm:inline">
                        {{ issue.assignee.name.split(' ')[0] }}
                    </span>
                    <span
                        class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full font-mono text-[10px] font-bold text-white ring-2 ring-white"
                        :style="{ backgroundColor: issue.assignee.avatar_color || '#1D4ED8' }"
                        :title="`${issue.assignee.name} (${issue.assignee.role})`"
                    >
                        {{ issue.assignee.initials }}
                    </span>
                </template>
                <span
                    v-else
                    class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full border border-dashed border-slate-300 font-mono text-[10px] font-medium text-slate-400"
                    :title="t('common.unassigned')"
                >
                    --
                </span>
            </div>
        </div>
    </article>
</template>
