<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import draggable from 'vuedraggable';
import { Plus } from 'lucide-vue-next';
import { useKanbanStore } from '@/stores/useKanbanStore';
import { useI18n } from '@/i18n';
import type { Column, DragChangeEvent, FilteredColumn } from '@/types/kanban';
import TaskCard from './TaskCard.vue';

const props = defineProps<{
    columnId: number;
}>();

const store = useKanbanStore();
const { t, columnName } = useI18n();
const isDesktop = ref<boolean>(typeof window !== 'undefined' ? window.innerWidth >= 1024 : true);
const syncViewport = (): void => {
    isDesktop.value = window.innerWidth >= 1024;
};
onMounted(() => window.addEventListener('resize', syncViewport));
onBeforeUnmount(() => window.removeEventListener('resize', syncViewport));

const column = computed<Column | undefined>(() => store.columns.find((c) => c.id === props.columnId));

const filteredColumn = computed<FilteredColumn | undefined>(() =>
    store.filteredColumns.find((c) => c.id === props.columnId)
);

const displayedCount = computed<number>(() =>
    store.isFilterActive
        ? filteredColumn.value?.filteredIssues?.length ?? 0
        : column.value?.issues?.length ?? 0
);

const totalColumnCount = computed<number>(() => column.value?.issues?.length ?? 0);

const columnAccentDot = computed<string>(() => {
    switch (column.value?.slug) {
        case 'backlog':
            return 'bg-slate-400';
        case 'in-progress':
            return 'bg-workbench-ink';
        case 'review':
            return 'bg-amber-500';
        case 'done':
            return 'bg-emerald-600';
        default:
            return 'bg-slate-400';
    }
});

const onDragStart = (): void => {
    store.capturePreDragSnapshot();
};

const onDragEnd = (): void => {
    store.finishDragging();
};

const onDragChange = (evt: DragChangeEvent): void => {
    if (evt.added || evt.moved) {
        void store.commitDragMove(props.columnId, evt);
    }
};
</script>

<template>
    <div
        v-if="column"
        :data-column-slug="column.slug"
        class="flex h-full min-h-[420px] w-[86vw] shrink-0 flex-col rounded-xl border border-workbench-track-border bg-workbench-track sm:w-[340px] lg:w-auto lg:min-w-0 lg:shrink"
        :class="store.isDragging ? '' : 'snap-center'"
    >
        <!-- Column Header -->
        <div class="flex items-center justify-between gap-2 border-b border-workbench-track-border px-3.5 py-2.5">
            <div class="flex min-w-0 items-center gap-2">
                <span class="h-2 w-2 shrink-0 rounded-full" :class="columnAccentDot"></span>
                <h2 class="truncate text-xs font-bold uppercase tracking-wider text-slate-800">
                    {{ columnName(column) }}
                </h2>
                <span
                    class="inline-flex min-w-[22px] items-center justify-center rounded-md border border-workbench-card-border bg-white px-1.5 py-0.5 font-mono text-[11px] font-semibold text-slate-700"
                >
                    <template v-if="store.isFilterActive">
                        {{ displayedCount }}/{{ totalColumnCount }}
                    </template>
                    <template v-else>
                        {{ totalColumnCount }}
                    </template>
                </span>
            </div>

            <button
                type="button"
                @click="store.openCreateDrawer(column.id)"
                class="inline-flex h-6 w-6 cursor-pointer items-center justify-center rounded-md border border-transparent text-slate-500 transition-colors hover:border-workbench-card-border hover:bg-white hover:text-workbench-ink"
                :title="t('column.addIssueTo', { column: columnName(column) })"
            >
                <Plus class="h-3.5 w-3.5" />
            </button>
        </div>

        <!-- Column Drop Area (100% full-height droppable surface) -->
        <div class="workbench-scroll relative flex flex-1 flex-col overflow-y-auto">
            <!-- Unfiltered Mode: Full 2-Way vuedraggable spanning full column height -->
            <template v-if="!store.isFilterActive">
                <draggable
                    v-model="column.issues"
                    group="kanban-issues"
                    item-key="id"
                    :animation="180"
                    :force-fallback="true"
                    :fallback-on-body="true"
                    :fallback-tolerance="3"
                    :scroll="isDesktop"
                    :empty-insert-threshold="80"
                    :swap-threshold="0.65"
                    :delay="140"
                    :delay-on-touch-only="true"
                    :touch-start-threshold="4"
                    ghost-class="kanban-ghost"
                    chosen-class="kanban-chosen"
                    drag-class="kanban-drag"
                    class="flex min-h-full flex-1 flex-col gap-2.5 p-2.5 pb-12"
                    @start="onDragStart"
                    @end="onDragEnd"
                    @change="onDragChange"
                >
                    <template #item="{ element }">
                        <TaskCard :issue="element" :drag-disabled="false" />
                    </template>
                </draggable>

                <div
                    v-if="column.issues.length === 0 && !store.isDragging"
                    class="pointer-events-none absolute inset-x-2.5 top-2.5 flex h-32 flex-col items-center justify-center rounded-lg border border-dashed border-slate-300 bg-workbench-canvas/70 px-4 text-center"
                >
                    <p class="text-xs font-medium text-slate-500">{{ t('column.emptyTitle') }}</p>
                    <p class="mt-0.5 text-[11px] text-slate-400">{{ t('column.emptySubtitle') }}</p>
                </div>
            </template>

            <!-- Filtered Mode: Instant Client-Side View -->
            <template v-else>
                <div class="flex min-h-full flex-1 flex-col gap-2.5 p-2.5">
                    <TaskCard
                        v-for="issue in filteredColumn?.filteredIssues || []"
                        :key="issue.id"
                        :issue="issue"
                        :drag-disabled="true"
                    />
                    <div
                        v-if="(filteredColumn?.filteredIssues?.length || 0) === 0"
                        class="flex h-32 flex-col items-center justify-center rounded-lg border border-dashed border-slate-300 bg-workbench-canvas/60 px-4 text-center"
                    >
                        <p class="text-xs font-medium text-slate-500">{{ t('column.filteredEmptyTitle') }}</p>
                        <p class="mt-0.5 text-[11px] text-slate-400">{{ t('column.filteredEmptySubtitle') }}</p>
                    </div>
                </div>
            </template>
        </div>

        <!-- Column Footer: Quick Add Trigger -->
        <div class="border-t border-workbench-track-border p-2">
            <button
                type="button"
                @click="store.openCreateDrawer(column.id)"
                class="flex w-full cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-transparent py-1.5 text-xs font-semibold text-slate-600 transition-colors hover:border-workbench-card-border hover:bg-white hover:text-workbench-ink"
            >
                <Plus class="h-3.5 w-3.5" />
                <span>{{ t('column.addIssue') }}</span>
            </button>
        </div>
    </div>
</template>
