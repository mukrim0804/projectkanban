<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';
import { useKanbanStore } from '@/stores/useKanbanStore';
import { initLocale, useI18n } from '@/i18n';
import type { BoardPageProps, SharedPageProps } from '@/types/kanban';
import TopToolbar from '@/Components/Kanban/TopToolbar.vue';
import GuideBanner from '@/Components/Kanban/GuideBanner.vue';
import FilterBar from '@/Components/Kanban/FilterBar.vue';
import KanbanColumn from '@/Components/Kanban/KanbanColumn.vue';
import IssueDrawer from '@/Components/Kanban/IssueDrawer.vue';
import TelemetryBar from '@/Components/Kanban/TelemetryBar.vue';
import ToastStack from '@/Components/Kanban/ToastStack.vue';

const { locale, t, columnName } = useI18n();
const page = usePage<SharedPageProps>();

watch(
    () => page.props.locale,
    (nextServerLocale) => {
        if (nextServerLocale) {
            initLocale(nextServerLocale);
        }
    }
);

watch(
    () => locale.value,
    () => {
        if (typeof document !== 'undefined') {
            document.title = `${t('page.title')} · ${t('app.shortTitle')}`;
        }
    },
    { immediate: true }
);

const props = withDefaults(defineProps<BoardPageProps>(), {
    initialTelemetry: null,
});

// Zero-Spinner Inertia Hydration -> Pinia Store (0 extra HTTP fetch!)
const store = useKanbanStore();
store.hydrate({
    initialColumns: props.initialColumns,
    members: props.members,
    sandbox: props.sandbox,
    initialTelemetry: props.initialTelemetry,
});

// Mobile Quick Column Switcher & Discrete 1-Column Edge Stepper during Touch Drag
type EdgeDirection = 'left' | 'right' | null;

const boardContainer = ref<HTMLDivElement | null>(null);
const activeMobileSlug = ref<string>(props.initialColumns[0]?.slug || 'backlog');
const edgeDirection = ref<EdgeDirection>(null);
const edgeArmed = ref<boolean>(true); // Must return finger toward center to re-arm next 1-column step
const canScrollLeft = ref<boolean>(false);
const canScrollRight = ref<boolean>(true);

let edgeDwellTimer: ReturnType<typeof setTimeout> | null = null;
let pendingEdgeDir: EdgeDirection = null;
let stepFlashTimer: ReturnType<typeof setTimeout> | null = null;
const isStepping = ref<boolean>(false);

const activeColumnIndex = computed<number>(() =>
    store.columns.findIndex((c) => c.slug === activeMobileSlug.value)
);

const leftColumnName = computed<string>(() =>
    activeColumnIndex.value > 0 ? columnName(store.columns[activeColumnIndex.value - 1]) : ''
);

const rightColumnName = computed<string>(() =>
    activeColumnIndex.value >= 0 && activeColumnIndex.value < store.columns.length - 1
        ? columnName(store.columns[activeColumnIndex.value + 1])
        : ''
);

const updateScrollBounds = (): void => {
    const idx = activeColumnIndex.value;
    canScrollLeft.value = idx > 0;
    canScrollRight.value = idx >= 0 && idx < store.columns.length - 1;
};

const scrollToColumn = (slug: string): void => {
    activeMobileSlug.value = slug;
    updateScrollBounds();
    const container = boardContainer.value;
    if (!container) return;
    const target = container.querySelector<HTMLElement>(`[data-column-slug="${slug}"]`);
    if (!target) return;

    const maxScroll = Math.max(0, container.scrollWidth - container.clientWidth);
    const desiredLeft = target.offsetLeft - (container.clientWidth - target.clientWidth) / 2;

    container.scrollTo({
        left: Math.max(0, Math.min(maxScroll, desiredLeft)),
        behavior: 'smooth',
    });
};

const onBoardScroll = (): void => {
    // Do not fight programmatic 1-column step animation
    if (isStepping.value) return;
    if (!boardContainer.value || window.innerWidth >= 1024) return;

    const containerRect = boardContainer.value.getBoundingClientRect();
    const center = containerRect.left + containerRect.width / 2;
    let closestSlug = activeMobileSlug.value;
    let closestDist = Infinity;

    const nodes = boardContainer.value.querySelectorAll<HTMLElement>('[data-column-slug]');
    nodes.forEach((node) => {
        const rect = node.getBoundingClientRect();
        const dist = Math.abs(rect.left + rect.width / 2 - center);
        if (dist < closestDist) {
            closestDist = dist;
            closestSlug = node.getAttribute('data-column-slug') ?? closestSlug;
        }
    });
    activeMobileSlug.value = closestSlug;
    updateScrollBounds();
};

const clearEdgeDwell = (): void => {
    if (edgeDwellTimer) {
        clearTimeout(edgeDwellTimer);
        edgeDwellTimer = null;
    }
    pendingEdgeDir = null;
};

const executeSingleColumnStep = (direction: 'left' | 'right'): void => {
    const currentIdx = activeColumnIndex.value;
    if (currentIdx === -1) return;

    const targetIdx =
        direction === 'right'
            ? Math.min(store.columns.length - 1, currentIdx + 1)
            : Math.max(0, currentIdx - 1);

    if (targetIdx === currentIdx) return;

    const targetCol = store.columns[targetIdx];
    if (!targetCol) return;

    // Lock edge immediately so holding at the edge moves EXACTLY 1 column
    edgeArmed.value = false;
    edgeDirection.value = direction;
    isStepping.value = true;

    if (typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function') {
        navigator.vibrate(18);
    }

    scrollToColumn(targetCol.slug);

    if (stepFlashTimer) clearTimeout(stepFlashTimer);
    stepFlashTimer = setTimeout(() => {
        isStepping.value = false;
        edgeDirection.value = null;
    }, 360);
};

const handlePointerMove = (evt: TouchEvent | PointerEvent | MouseEvent): void => {
    if (!store.isDragging || window.innerWidth >= 1024) return;

    let clientX: number | null = null;
    if ('touches' in evt && evt.touches.length > 0) {
        clientX = evt.touches[0]?.clientX ?? null;
    } else if ('clientX' in evt && typeof evt.clientX === 'number') {
        clientX = evt.clientX;
    }

    if (clientX === null) return;

    const vw = window.innerWidth;
    const edgeZone = Math.min(64, Math.max(44, vw * 0.14));
    const resetHysteresis = 22;

    // Re-arm once finger moves back into the center zone
    if (!edgeArmed.value) {
        if (clientX > edgeZone + resetHysteresis && clientX < vw - edgeZone - resetHysteresis) {
            edgeArmed.value = true;
        }
        return;
    }

    // Check left edge
    if (clientX < edgeZone && canScrollLeft.value) {
        if (pendingEdgeDir !== 'left') {
            clearEdgeDwell();
            pendingEdgeDir = 'left';
            edgeDwellTimer = setTimeout(() => {
                if (store.isDragging && edgeArmed.value && pendingEdgeDir === 'left') {
                    executeSingleColumnStep('left');
                }
                clearEdgeDwell();
            }, 110);
        }
        return;
    }

    // Check right edge
    if (clientX > vw - edgeZone && canScrollRight.value) {
        if (pendingEdgeDir !== 'right') {
            clearEdgeDwell();
            pendingEdgeDir = 'right';
            edgeDwellTimer = setTimeout(() => {
                if (store.isDragging && edgeArmed.value && pendingEdgeDir === 'right') {
                    executeSingleColumnStep('right');
                }
                clearEdgeDwell();
            }, 110);
        }
        return;
    }

    // Inside center area: cancel pending edge dwell
    clearEdgeDwell();
};

const startEdgeStepper = (): void => {
    updateScrollBounds();
    edgeArmed.value = true;
    edgeDirection.value = null;
    isStepping.value = false;
    clearEdgeDwell();
    window.addEventListener('touchmove', handlePointerMove, { passive: true });
    window.addEventListener('pointermove', handlePointerMove, { passive: true });
    window.addEventListener('mousemove', handlePointerMove, { passive: true });
};

const stopEdgeStepper = (): void => {
    window.removeEventListener('touchmove', handlePointerMove);
    window.removeEventListener('pointermove', handlePointerMove);
    window.removeEventListener('mousemove', handlePointerMove);
    clearEdgeDwell();
    if (stepFlashTimer) {
        clearTimeout(stepFlashTimer);
        stepFlashTimer = null;
    }
    edgeDirection.value = null;
    edgeArmed.value = true;
    isStepping.value = false;
};

watch(
    () => store.isDragging,
    (dragging) => {
        if (dragging) {
            startEdgeStepper();
        } else {
            stopEdgeStepper();
            if (window.innerWidth < 1024 && activeMobileSlug.value) {
                setTimeout(() => {
                    scrollToColumn(activeMobileSlug.value);
                }, 60);
            }
        }
    }
);

onBeforeUnmount(() => {
    stopEdgeStepper();
});
</script>

<template>
    <Head :title="t('page.title')" />

    <div class="flex min-h-screen flex-col bg-workbench-canvas pb-14">
        <TopToolbar />
        <GuideBanner />
        <FilterBar />

        <!-- Mobile Quick Column Tabs (< lg) -->
        <nav
            :aria-label="t('board.mobileColumnNav')"
            class="mx-auto mt-3 flex w-full max-w-[1600px] items-center gap-1.5 overflow-x-auto px-4 lg:hidden"
        >
            <button
                v-for="col in store.filteredColumns"
                :key="col.id"
                type="button"
                @click="scrollToColumn(col.slug)"
                class="inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded-md border px-2.5 py-1.5 text-xs font-semibold transition-colors"
                :class="
                    activeMobileSlug === col.slug
                        ? 'border-workbench-ink bg-workbench-ink text-white'
                        : 'border-workbench-card-border bg-white text-slate-700 hover:bg-slate-50'
                "
            >
                <span>{{ columnName(col) }}</span>
                <span
                    class="rounded px-1 font-mono text-[10px]"
                    :class="
                        activeMobileSlug === col.slug
                            ? 'bg-white/20 text-white'
                            : 'bg-workbench-track text-slate-600'
                    "
                >
                    {{ store.isFilterActive ? col.filteredIssues.length : col.issues.length }}
                </span>
            </button>
        </nav>

        <!-- Main Kanban Board Workspace -->
        <main class="relative mx-auto flex w-full max-w-[1600px] flex-1 flex-col px-4 py-4 sm:px-6">
            <!-- Mobile 1-Step Edge Indicators while Holding Card -->
            <div
                v-if="store.isDragging && canScrollLeft"
                class="pointer-events-none fixed top-1/2 left-1.5 z-40 flex -translate-y-1/2 items-center gap-1 rounded-full border px-2 py-2 shadow-md transition-all duration-150 lg:hidden"
                :class="
                    edgeDirection === 'left'
                        ? 'scale-105 border-workbench-ink bg-workbench-ink text-white'
                        : edgeArmed
                            ? 'border-workbench-card-border bg-white/95 text-slate-700'
                            : 'border-slate-200 bg-white/60 text-slate-400'
                "
            >
                <ChevronLeft class="h-4 w-4" />
                <span v-if="edgeDirection === 'left' && leftColumnName" class="pr-1 text-[10px] font-bold">
                    {{ leftColumnName }}
                </span>
            </div>

            <div
                v-if="store.isDragging && canScrollRight"
                class="pointer-events-none fixed top-1/2 right-1.5 z-40 flex -translate-y-1/2 items-center gap-1 rounded-full border px-2 py-2 shadow-md transition-all duration-150 lg:hidden"
                :class="
                    edgeDirection === 'right'
                        ? 'scale-105 border-workbench-ink bg-workbench-ink text-white'
                        : edgeArmed
                            ? 'border-workbench-card-border bg-white/95 text-slate-700'
                            : 'border-slate-200 bg-white/60 text-slate-400'
                "
            >
                <span v-if="edgeDirection === 'right' && rightColumnName" class="pl-1 text-[10px] font-bold">
                    {{ rightColumnName }}
                </span>
                <ChevronRight class="h-4 w-4" />
            </div>

            <div
                ref="boardContainer"
                @scroll.passive="onBoardScroll"
                class="workbench-scroll flex flex-1 gap-4 overflow-x-auto pb-2 lg:grid lg:grid-cols-4 lg:overflow-x-visible"
                :class="store.isDragging ? 'touch-none' : 'snap-x snap-mandatory'"
            >
                <KanbanColumn
                    v-for="col in store.columns"
                    :key="col.id"
                    :column-id="col.id"
                />
            </div>
        </main>

        <IssueDrawer />
        <ToastStack />
        <TelemetryBar />
    </div>
</template>
