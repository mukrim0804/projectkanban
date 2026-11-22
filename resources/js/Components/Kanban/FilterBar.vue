<script setup>
import { Filter, Search, X } from 'lucide-vue-next';
import { useKanbanStore } from '@/stores/useKanbanStore';

const store = useKanbanStore();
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
                        placeholder="Cari kode (DEV-102) atau judul..."
                        class="w-full rounded-md border border-workbench-card-border bg-workbench-canvas py-1.5 pr-8 pl-8 text-xs text-slate-900 placeholder:text-slate-400 focus:border-workbench-ink focus:bg-white focus:outline-none"
                    />
                    <button
                        v-if="store.filters.search"
                        type="button"
                        @click="store.filters.search = ''"
                        class="absolute top-1/2 right-2 -translate-y-1/2 cursor-pointer text-slate-400 hover:text-slate-700"
                        aria-label="Hapus pencarian"
                    >
                        <X class="h-3.5 w-3.5" />
                    </button>
                </div>

                <!-- Type Filter -->
                <select
                    v-model="store.filters.type"
                    aria-label="Filter tipe tiket"
                    class="rounded-md border border-workbench-card-border bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 focus:border-workbench-ink focus:outline-none"
                >
                    <option value="all">Tipe: Semua</option>
                    <option value="feature">Feature</option>
                    <option value="bug">Bug</option>
                    <option value="refactor">Refactor</option>
                </select>

                <!-- Priority Filter -->
                <select
                    v-model="store.filters.priority"
                    aria-label="Filter prioritas tiket"
                    class="rounded-md border border-workbench-card-border bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 focus:border-workbench-ink focus:outline-none"
                >
                    <option value="all">Prioritas: Semua</option>
                    <option value="urgent">Urgent</option>
                    <option value="high">High</option>
                    <option value="medium">Medium</option>
                    <option value="low">Low</option>
                </select>

                <!-- Assignee Filter -->
                <select
                    v-model="store.filters.assigneeId"
                    aria-label="Filter assignee"
                    class="rounded-md border border-workbench-card-border bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 focus:border-workbench-ink focus:outline-none"
                >
                    <option value="all">Assignee: Semua</option>
                    <option v-for="member in store.members" :key="member.id" :value="String(member.id)">
                        {{ member.name }}
                    </option>
                    <option value="unassigned">Unassigned</option>
                </select>

                <!-- Clear Filter Button -->
                <button
                    v-if="store.isFilterActive"
                    type="button"
                    @click="store.clearFilters()"
                    class="inline-flex cursor-pointer items-center justify-center gap-1 rounded-md border border-workbench-ink/30 bg-blue-50 px-2.5 py-1.5 text-xs font-semibold text-workbench-ink transition-colors hover:bg-blue-100"
                >
                    <X class="h-3.5 w-3.5" />
                    <span>Clear Filter</span>
                </button>
            </div>

            <!-- Right: Client-Side Filter Telemetry Meta -->
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-workbench-track pt-2 text-[11px] lg:justify-end lg:border-t-0 lg:pt-0">
                <span class="inline-flex items-center gap-1.5 font-mono text-slate-500">
                    <Filter class="h-3 w-3 text-slate-400" />
                    <span>
                        <strong class="font-semibold text-slate-800">{{ store.filteredIssuesCount }}</strong>
                        / {{ store.totalIssuesCount }} issues
                    </span>
                    <span class="text-slate-300">|</span>
                    <span class="text-emerald-700">Pinia Getter (0ms)</span>
                </span>
                <span
                    v-if="store.isFilterActive"
                    class="rounded border border-amber-200 bg-amber-50 px-2 py-0.5 text-[11px] font-medium text-amber-800"
                >
                    Drag dijeda saat filter aktif â€” ubah status via Drawer atau Clear Filter
                </span>
            </div>
        </div>
    </section>
</template>
