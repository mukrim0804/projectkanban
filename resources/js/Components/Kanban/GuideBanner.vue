<script setup lang="ts">
import { ArrowRight, X } from 'lucide-vue-next';
import { useKanbanStore } from '@/stores/useKanbanStore';
import { useI18n } from '@/i18n';

const store = useKanbanStore();
const { t } = useI18n();
</script>

<template>
    <div
        v-if="store.showGuideBanner"
        class="border-b border-workbench-track-border bg-blue-50/85"
    >
        <div class="mx-auto flex max-w-[1600px] items-start justify-between gap-3 px-4 py-2.5 sm:items-center sm:px-6">
            <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-700">
                <span class="inline-flex flex-wrap items-center gap-1.5 font-medium">
                    <span>
                        <strong class="font-semibold text-slate-900">1.</strong> {{ t('guide.step1Prefix') }}
                        <code class="rounded bg-white px-1 py-0.5 font-mono text-[11px] font-semibold text-workbench-ink ring-1 ring-workbench-ink/20">DEV-102</code>
                        {{ t('guide.step1Suffix') }}
                    </span>
                    <ArrowRight class="h-3 w-3 shrink-0 text-slate-400" />
                    <span>
                        <strong class="font-semibold text-slate-900">2.</strong> {{ t('guide.step2') }}
                    </span>
                    <ArrowRight class="h-3 w-3 shrink-0 text-slate-400" />
                    <span>
                        <strong class="font-semibold text-slate-900">3.</strong> {{ t('guide.step3Prefix') }}
                        <strong class="font-semibold text-red-700">{{ t('guide.step3Highlight') }}</strong>
                        {{ t('guide.step3Suffix') }}
                    </span>
                </span>
            </div>

            <button
                type="button"
                @click="store.showGuideBanner = false"
                class="shrink-0 cursor-pointer rounded p-1 text-slate-400 transition-colors hover:bg-white hover:text-slate-700"
                :aria-label="t('guide.dismiss')"
            >
                <X class="h-3.5 w-3.5" />
            </button>
        </div>
    </div>
</template>
