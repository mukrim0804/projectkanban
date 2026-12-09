<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { AlertTriangle, ArrowUpRight, Globe, Layers, Plus, RotateCcw } from 'lucide-vue-next';
import { useKanbanStore } from '@/stores/useKanbanStore';
import { useI18n } from '@/i18n';
import type { SharedPageProps } from '@/types/kanban';

const store = useKanbanStore();
const page = usePage<SharedPageProps>();
const { locale, t, toggleLocale } = useI18n();
const portfolioUrl: string = page.props.portfolioUrl || 'https://mukrim.my.id';
</script>

<template>
    <header class="sticky top-0 z-30 border-b border-workbench-track-border bg-white/95 backdrop-blur-xs">
        <div class="mx-auto flex max-w-[1600px] flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6">
            <!-- Left: Workbench Identity -->
            <div class="flex min-w-0 items-center gap-3">
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-workbench-ink/20 bg-workbench-ink text-white shadow-xs">
                    <Layers class="h-4.5 w-4.5" />
                </div>
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="truncate text-sm font-bold tracking-tight text-slate-900 sm:text-base">
                            {{ t('app.title') }}
                        </h1>
                        <span
                            class="inline-flex items-center gap-1 rounded border border-workbench-card-border bg-workbench-canvas px-1.5 py-0.5 font-mono text-[11px] font-medium text-slate-600"
                            :title="t('toolbar.sandboxTitle')"
                        >
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                            {{ store.sandbox.token || 'SANDBOX' }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- Right: Controls -->
            <div class="flex flex-wrap items-center gap-2">
                <!-- 1-Click ID / EN Language Toggle (visible on desktop & mobile) -->
                <button
                    type="button"
                    @click="toggleLocale()"
                    :title="t('toolbar.languageToggleTitle')"
                    :aria-label="t('toolbar.languageToggleAria')"
                    data-testid="lang-toggle"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-workbench-card-border bg-white px-2.5 py-1.5 font-mono text-xs font-semibold text-slate-700 transition-colors hover:border-slate-400 hover:bg-slate-50"
                >
                    <Globe class="h-3.5 w-3.5 shrink-0 text-workbench-ink" />
                    <span :class="locale === 'id' ? 'font-bold text-workbench-ink' : 'text-slate-400'">ID</span>
                    <span class="text-slate-300">/</span>
                    <span :class="locale === 'en' ? 'font-bold text-workbench-ink' : 'text-slate-400'">EN</span>
                </button>

                <!-- Simulate API Failure Switch -->
                <button
                    type="button"
                    @click="store.toggleSimulateFailure()"
                    :aria-pressed="store.simulateFailure"
                    class="inline-flex cursor-pointer items-center gap-2 rounded-lg border px-2.5 py-1.5 text-xs font-semibold transition-colors"
                    :class="
                        store.simulateFailure
                            ? 'border-red-300 bg-red-50 text-red-700 hover:bg-red-100'
                            : 'border-workbench-card-border bg-white text-slate-700 hover:border-slate-400 hover:bg-slate-50'
                    "
                    :title="t('toolbar.simulateFailureTooltip')"
                >
                    <AlertTriangle
                        class="h-3.5 w-3.5 shrink-0"
                        :class="store.simulateFailure ? 'text-red-600' : 'text-slate-400'"
                    />
                    <span class="hidden sm:inline">{{ t('toolbar.simulateFailure') }}</span>
                    <span class="sm:hidden">{{ t('toolbar.simulateFailureShort') }}</span>
                    <span
                        class="relative inline-flex h-4 w-7 shrink-0 items-center rounded-full transition-colors"
                        :class="store.simulateFailure ? 'bg-red-600' : 'bg-slate-300'"
                    >
                        <span
                            class="inline-block h-3 w-3 transform rounded-full bg-white transition-transform"
                            :class="store.simulateFailure ? 'translate-x-3.5' : 'translate-x-0.5'"
                        ></span>
                    </span>
                </button>

                <!-- Reset Demo -->
                <button
                    type="button"
                    @click="store.resetDemo()"
                    :disabled="store.isResetting"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-workbench-card-border bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 transition-colors hover:border-slate-400 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-60"
                >
                    <RotateCcw class="h-3.5 w-3.5" :class="{ 'animate-spin': store.isResetting }" />
                    <span>{{ store.isResetting ? t('toolbar.resetting') : t('toolbar.resetDemo') }}</span>
                </button>

                <!-- Create New Issue -->
                <button
                    type="button"
                    @click="store.openCreateDrawer()"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-workbench-ink px-3 py-1.5 text-xs font-semibold text-white transition-colors hover:bg-workbench-ink-dark"
                >
                    <Plus class="h-3.5 w-3.5" />
                    <span>{{ t('toolbar.newIssue') }}</span>
                </button>

                <!-- Portfolio Back Link -->
                <a
                    :href="portfolioUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    :title="t('toolbar.backToPortfolio')"
                    class="hidden items-center gap-1 rounded-lg border border-transparent px-2 py-1.5 text-xs font-medium text-slate-500 transition-colors hover:border-workbench-card-border hover:bg-slate-50 hover:text-slate-800 xl:inline-flex"
                >
                    <span>mukrim.my.id</span>
                    <ArrowUpRight class="h-3.5 w-3.5" />
                </a>
            </div>
        </div>
    </header>
</template>
