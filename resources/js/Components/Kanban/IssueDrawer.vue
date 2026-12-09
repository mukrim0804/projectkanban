<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { AlertTriangle, Check, Plus, Trash2, X } from 'lucide-vue-next';
import { useKanbanStore } from '@/stores/useKanbanStore';
import { useI18n } from '@/i18n';
import type { IssueFormPayload, IssuePriority, IssueType, ValidationErrors } from '@/types/kanban';

const store = useKanbanStore();
const { t, columnName, typeLabel, priorityLabel } = useI18n();

const isOpen = computed<boolean>(() => store.drawerMode !== 'closed');
const isEdit = computed<boolean>(() => store.drawerMode === 'edit');
const isCreate = computed<boolean>(() => store.drawerMode === 'create');

const confirmDelete = ref<boolean>(false);
const validationErrors = ref<ValidationErrors>({});

interface IssueDrawerForm {
    column_id: number | null;
    title: string;
    description: string;
    type: IssueType;
    priority: IssuePriority;
    assignee_id: string;
}

const form = reactive<IssueDrawerForm>({
    column_id: null,
    title: '',
    description: '',
    type: 'feature',
    priority: 'medium',
    assignee_id: '',
});

const syncFormFromState = (): void => {
    confirmDelete.value = false;
    validationErrors.value = {};

    if (store.drawerMode === 'edit' && store.selectedIssue) {
        const issue = store.selectedIssue;
        form.column_id = issue.column_id;
        form.title = issue.title;
        form.description = issue.description || '';
        form.type = issue.type;
        form.priority = issue.priority;
        form.assignee_id = issue.assignee_id ? String(issue.assignee_id) : '';
    } else if (store.drawerMode === 'create') {
        form.column_id = store.createDefaultColumnId ?? store.columns[0]?.id ?? null;
        form.title = '';
        form.description = '';
        form.type = 'feature';
        form.priority = 'medium';
        form.assignee_id = store.members[0]?.id ? String(store.members[0].id) : '';
    }
};

watch(
    () => [store.drawerMode, store.selectedIssueId, store.createDefaultColumnId] as const,
    () => {
        if (isOpen.value) {
            syncFormFromState();
        }
    },
    { immediate: true }
);

const handleSubmit = async (): Promise<void> => {
    validationErrors.value = {};

    if (!form.title.trim() || form.title.trim().length < 3) {
        validationErrors.value = { title: [t('drawer.validation.titleMin')] };
        return;
    }

    const payload: IssueFormPayload = {
        column_id: Number(form.column_id),
        title: form.title.trim(),
        description: form.description.trim(),
        type: form.type,
        priority: form.priority,
        assignee_id: form.assignee_id ? Number(form.assignee_id) : null,
    };

    const res =
        isEdit.value && store.selectedIssueId !== null
            ? await store.updateIssue(store.selectedIssueId, payload)
            : await store.createIssue(payload);

    if (!res.ok && res.errors) {
        validationErrors.value = res.errors;
    }
};

const handleDelete = async (): Promise<void> => {
    if (store.selectedIssueId === null) return;
    await store.deleteIssue(store.selectedIssueId);
    confirmDelete.value = false;
};

const onKeyDown = (e: KeyboardEvent): void => {
    if (e.key === 'Escape' && isOpen.value) {
        store.closeDrawer();
    }
};

onMounted(() => window.addEventListener('keydown', onKeyDown));
onBeforeUnmount(() => window.removeEventListener('keydown', onKeyDown));
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition-opacity duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition-opacity duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="isOpen"
                class="fixed inset-0 z-40 bg-slate-900/35"
                @click="store.closeDrawer()"
            ></div>
        </Transition>

        <Transition
            enter-active-class="transition-transform duration-200 ease-out"
            enter-from-class="translate-x-full"
            enter-to-class="translate-x-0"
            leave-active-class="transition-transform duration-150 ease-in"
            leave-from-class="translate-x-0"
            leave-to-class="translate-x-full"
        >
            <aside
                v-if="isOpen"
                role="dialog"
                aria-modal="true"
                class="fixed top-0 right-0 z-50 flex h-full w-full max-w-lg flex-col border-l border-workbench-card-border bg-white shadow-2xl"
            >
                <!-- Drawer Header -->
                <div class="flex items-center justify-between gap-3 border-b border-workbench-track-border bg-workbench-canvas px-5 py-4">
                    <div class="flex min-w-0 items-center gap-2.5">
                        <span
                            v-if="isEdit && store.selectedIssue"
                            class="rounded border border-workbench-card-border bg-white px-2 py-0.5 font-mono text-xs font-bold text-workbench-ink"
                        >
                            {{ store.selectedIssue.ticket_code }}
                        </span>
                        <span
                            v-else
                            class="rounded border border-workbench-ink/25 bg-blue-50 px-2 py-0.5 font-mono text-xs font-bold text-workbench-ink"
                        >
                            {{ t('drawer.newIssueBadge') }}
                        </span>
                        <span
                            v-if="isEdit && store.selectedIssue"
                            class="truncate font-mono text-[11px] text-slate-500"
                        >
                            pos:{{ store.selectedIssue.position_display }}
                        </span>
                    </div>

                    <button
                        type="button"
                        @click="store.closeDrawer()"
                        class="cursor-pointer rounded-md p-1.5 text-slate-500 transition-colors hover:bg-white hover:text-slate-900"
                        :aria-label="t('drawer.closeAria')"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <!-- Simulate Failure Warning Banner inside Drawer -->
                <div
                    v-if="store.simulateFailure"
                    class="flex items-center gap-2 border-b border-red-200 bg-red-50 px-5 py-2 text-xs font-medium text-red-700"
                >
                    <AlertTriangle class="h-3.5 w-3.5 shrink-0" />
                    <span>
                        <template v-if="t('drawer.simulateWarningPrefix')">{{ t('drawer.simulateWarningPrefix') }} </template>
                        <strong>{{ t('drawer.simulateWarningHighlight') }}</strong>
                        {{ t('drawer.simulateWarningSuffix') }}
                    </span>
                </div>

                <!-- Drawer Body -->
                <form @submit.prevent="handleSubmit" class="workbench-scroll flex flex-1 flex-col gap-4 overflow-y-auto px-5 py-5">
                    <!-- Title -->
                    <div>
                        <label class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-600">
                            {{ t('drawer.titleLabel') }} <span class="text-red-500">*</span>
                        </label>
                        <input
                            v-model="form.title"
                            type="text"
                            maxlength="180"
                            :placeholder="t('drawer.titlePlaceholder')"
                            class="w-full rounded-lg border border-workbench-card-border bg-white px-3 py-2 text-sm font-medium text-slate-900 placeholder:text-slate-400 focus:border-workbench-ink focus:outline-none"
                            required
                        />
                        <p v-if="validationErrors.title" class="mt-1 text-xs text-red-600">
                            {{ validationErrors.title[0] }}
                        </p>
                    </div>

                    <!-- Status Column + Assignee -->
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-600">
                                {{ t('drawer.columnLabel') }}
                            </label>
                            <select
                                v-model="form.column_id"
                                class="w-full rounded-lg border border-workbench-card-border bg-workbench-canvas px-3 py-2 text-xs font-semibold text-slate-800 focus:border-workbench-ink focus:bg-white focus:outline-none"
                            >
                                <option v-for="col in store.columns" :key="col.id" :value="col.id">
                                    {{ columnName(col) }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-600">
                                {{ t('drawer.assigneeLabel') }}
                            </label>
                            <select
                                v-model="form.assignee_id"
                                class="w-full rounded-lg border border-workbench-card-border bg-workbench-canvas px-3 py-2 text-xs font-semibold text-slate-800 focus:border-workbench-ink focus:bg-white focus:outline-none"
                            >
                                <option value="">{{ t('common.unassigned') }}</option>
                                <option v-for="member in store.members" :key="member.id" :value="String(member.id)">
                                    {{ member.name }} ({{ member.role }})
                                </option>
                            </select>
                        </div>
                    </div>

                    <!-- Type + Priority -->
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-600">
                                {{ t('drawer.typeLabel') }}
                            </label>
                            <select
                                v-model="form.type"
                                class="w-full rounded-lg border border-workbench-card-border bg-workbench-canvas px-3 py-2 text-xs font-semibold text-slate-800 focus:border-workbench-ink focus:bg-white focus:outline-none"
                            >
                                <option value="feature">{{ typeLabel('feature') }}</option>
                                <option value="bug">{{ typeLabel('bug') }}</option>
                                <option value="refactor">{{ typeLabel('refactor') }}</option>
                            </select>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-600">
                                {{ t('drawer.priorityLabel') }}
                            </label>
                            <select
                                v-model="form.priority"
                                class="w-full rounded-lg border border-workbench-card-border bg-workbench-canvas px-3 py-2 text-xs font-semibold text-slate-800 focus:border-workbench-ink focus:bg-white focus:outline-none"
                            >
                                <option value="urgent">{{ priorityLabel('urgent') }}</option>
                                <option value="high">{{ priorityLabel('high') }}</option>
                                <option value="medium">{{ priorityLabel('medium') }}</option>
                                <option value="low">{{ priorityLabel('low') }}</option>
                            </select>
                        </div>
                    </div>

                    <!-- Description -->
                    <div class="flex-1">
                        <label class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-600">
                            {{ t('drawer.descriptionLabel') }}
                        </label>
                        <textarea
                            v-model="form.description"
                            rows="6"
                            maxlength="2000"
                            :placeholder="t('drawer.descriptionPlaceholder')"
                            class="w-full resize-y rounded-lg border border-workbench-card-border bg-white px-3 py-2.5 text-sm leading-relaxed text-slate-800 placeholder:text-slate-400 focus:border-workbench-ink focus:outline-none"
                        ></textarea>
                    </div>

                    <!-- Technical Metadata Box (Edit Mode) -->
                    <div
                        v-if="isEdit && store.selectedIssue"
                        class="rounded-lg border border-workbench-track-border bg-workbench-canvas p-3 font-mono text-[11px] text-slate-600"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span>{{ t('drawer.issueIdLabel') }}: #{{ store.selectedIssue.id }}</span>
                            <span>DECIMAL(20,10): {{ store.selectedIssue.position }}</span>
                        </div>
                    </div>

                    <!-- Footer Actions -->
                    <div class="mt-auto flex flex-wrap items-center justify-between gap-3 border-t border-workbench-track-border pt-4">
                        <!-- Delete Control (Edit Only) -->
                        <div v-if="isEdit" class="flex items-center gap-2">
                            <template v-if="!confirmDelete">
                                <button
                                    type="button"
                                    @click="confirmDelete = true"
                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs font-semibold text-red-700 transition-colors hover:bg-red-100"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                    <span>{{ t('common.delete') }}</span>
                                </button>
                            </template>
                            <template v-else>
                                <button
                                    type="button"
                                    @click="handleDelete"
                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-red-600 px-3 py-2 text-xs font-semibold text-white transition-colors hover:bg-red-700"
                                >
                                    <Check class="h-3.5 w-3.5" />
                                    <span>{{ t('common.confirmDelete') }}</span>
                                </button>
                                <button
                                    type="button"
                                    @click="confirmDelete = false"
                                    class="cursor-pointer rounded-lg border border-workbench-card-border px-2.5 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50"
                                >
                                    {{ t('common.cancel') }}
                                </button>
                            </template>
                        </div>
                        <div v-else></div>

                        <!-- Save / Create -->
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="store.closeDrawer()"
                                class="cursor-pointer rounded-lg border border-workbench-card-border bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 transition-colors hover:bg-slate-50"
                            >
                                {{ t('common.cancel') }}
                            </button>
                            <button
                                type="submit"
                                :disabled="store.isSubmittingForm"
                                class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-workbench-ink px-4 py-2 text-xs font-semibold text-white transition-colors hover:bg-workbench-ink-dark disabled:cursor-not-allowed disabled:opacity-60"
                            >
                                <component :is="isCreate ? Plus : Check" class="h-3.5 w-3.5" />
                                <span>
                                    {{
                                        store.isSubmittingForm
                                            ? t('common.saving')
                                            : isCreate
                                                ? t('drawer.createSubmit')
                                                : t('drawer.saveSubmit')
                                    }}
                                </span>
                            </button>
                        </div>
                    </div>
                </form>
            </aside>
        </Transition>
    </Teleport>
</template>
