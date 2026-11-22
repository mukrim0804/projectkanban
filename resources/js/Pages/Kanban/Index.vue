<script setup>
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useKanbanStore } from '@/stores/useKanbanStore';
import TopToolbar from '@/Components/Kanban/TopToolbar.vue';
import GuideBanner from '@/Components/Kanban/GuideBanner.vue';
import FilterBar from '@/Components/Kanban/FilterBar.vue';
import KanbanColumn from '@/Components/Kanban/KanbanColumn.vue';
import IssueDrawer from '@/Components/Kanban/IssueDrawer.vue';
import TelemetryBar from '@/Components/Kanban/TelemetryBar.vue';
import ToastStack from '@/Components/Kanban/ToastStack.vue';

const props = defineProps({
    initialColumns: {
        type: Array,
        required: true,
    },
    members: {
        type: Array,
        required: true,
    },
    sandbox: {
        type: Object,
        required: true,
    },
    initialTelemetry: {
        type: Object,
        default: null,
    },
});

// Zero-Spinner Inertia Hydration -> Pinia Store (0 extra HTTP fetch!)
const store = useKanbanStore();
store.hydrate({
    initialColumns: props.initialColumns,
    members: props.members,
    sandbox: props.sandbox,
    initialTelemetry: props.initialTelemetry,
});

// Mobile Quick Column Switcher
const boardContainer = ref(null);
const activeMobileSlug = ref(props.initialColumns[0]?.slug || 'backlog');

const scrollToColumn = (slug) => {
    activeMobileSlug.value = slug;
    if (!boardContainer.value) return;
    const target = boardContainer.value.querySelector(`[data-column-slug="${slug}"]`);
    if (target) {
        target.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
    }
};

const onBoardScroll = () => {
    if (!boardContainer.value || window.innerWidth >= 1024) return;
    const containerRect = boardContainer.value.getBoundingClientRect();
    const center = containerRect.left + containerRect.width / 2;
    let closestSlug = activeMobileSlug.value;
    let closestDist = Infinity;

    const nodes = boardContainer.value.querySelectorAll('[data-column-slug]');
    nodes.forEach((node) => {
        const rect = node.getBoundingClientRect();
        const dist = Math.abs(rect.left + rect.width / 2 - center);
        if (dist < closestDist) {
            closestDist = dist;
            closestSlug = node.getAttribute('data-column-slug');
        }
    });
    activeMobileSlug.value = closestSlug;
};
</script>

<template>
    <Head title="Sprint Board" />

    <div class="flex min-h-screen flex-col bg-workbench-canvas pb-14">
        <TopToolbar />
        <GuideBanner />
        <FilterBar />

        <!-- Mobile Quick Column Tabs (< lg) -->
        <nav
            aria-label="Navigasi kolom mobile"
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
                <span>{{ col.name }}</span>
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
        <main class="mx-auto flex w-full max-w-[1600px] flex-1 flex-col px-4 py-4 sm:px-6">
            <div
                ref="boardContainer"
                @scroll.passive="onBoardScroll"
                class="workbench-scroll flex flex-1 snap-x snap-mandatory gap-4 overflow-x-auto pb-2 lg:grid lg:grid-cols-4 lg:overflow-x-visible"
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
