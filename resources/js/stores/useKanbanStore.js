import axios from 'axios';
import { defineStore } from 'pinia';
import { columnName, t } from '@/i18n';

const deepClone = (value) => JSON.parse(JSON.stringify(value));

const formatTime = () => {
    const now = new Date();
    return now.toTimeString().slice(0, 8);
};

export const useKanbanStore = defineStore('kanban', {
    state: () => ({
        columns: [],
        members: [],
        sandbox: {
            token: '',
            maxIssues: 40,
            rebalanceThreshold: '0.0000100000',
            positionStep: '1000.0000000000',
        },
        hydrated: false,

        // Reactive client-side filters (0 server queries)
        filters: {
            search: '',
            type: 'all',
            priority: 'all',
            assigneeId: 'all',
        },

        // Special HR demo toggle for Optimistic UI rollback proof
        simulateFailure: false,

        // UI & animation states
        preDragSnapshot: null,
        isDragging: false,
        syncingIssueIds: [],
        rollbackFlashIssueId: null,
        syncedFlashIssueId: null,
        isResetting: false,
        isSubmittingForm: false,

        // Drawer state ('closed' | 'edit' | 'create')
        drawerMode: 'closed',
        selectedIssueId: null,
        createDefaultColumnId: null,

        // Dismissible 3-step HR guide banner
        showGuideBanner: true,

        // Telemetry Bar & Proof Indicator history
        telemetryExpanded: false,
        telemetryLogs: [],

        // Toast notifications
        toasts: [],
    }),

    getters: {
        isFilterActive(state) {
            return (
                state.filters.search.trim() !== '' ||
                state.filters.type !== 'all' ||
                state.filters.priority !== 'all' ||
                state.filters.assigneeId !== 'all'
            );
        },

        totalIssuesCount(state) {
            return state.columns.reduce((sum, col) => sum + col.issues.length, 0);
        },

        filteredColumns(state) {
            const keyword = state.filters.search.trim().toLowerCase();
            const typeFilter = state.filters.type;
            const priorityFilter = state.filters.priority;
            const assigneeFilter = state.filters.assigneeId;

            return state.columns.map((col) => {
                const issues = col.issues.filter((issue) => {
                    if (typeFilter !== 'all' && issue.type !== typeFilter) {
                        return false;
                    }
                    if (priorityFilter !== 'all' && issue.priority !== priorityFilter) {
                        return false;
                    }
                    if (assigneeFilter !== 'all') {
                        if (assigneeFilter === 'unassigned') {
                            if (issue.assignee_id !== null) return false;
                        } else if (Number(issue.assignee_id) !== Number(assigneeFilter)) {
                            return false;
                        }
                    }
                    if (keyword !== '') {
                        const haystack = `${issue.ticket_code} ${issue.title} ${issue.description || ''}`.toLowerCase();
                        if (!haystack.includes(keyword)) {
                            return false;
                        }
                    }
                    return true;
                });

                return {
                    ...col,
                    filteredIssues: issues,
                };
            });
        },

        filteredIssuesCount() {
            return this.filteredColumns.reduce((sum, col) => sum + col.filteredIssues.length, 0);
        },

        selectedIssue(state) {
            if (!state.selectedIssueId) return null;
            for (const col of state.columns) {
                const found = col.issues.find((i) => i.id === state.selectedIssueId);
                if (found) return found;
            }
            return null;
        },

        latestTelemetry(state) {
            return state.telemetryLogs[0] || null;
        },

        memberMap(state) {
            const map = {};
            for (const m of state.members) {
                map[m.id] = m;
            }
            return map;
        },
    },

    actions: {
        /**
         * Inertia Hydration: directly hydrate Pinia from server-rendered Inertia props (0 extra fetch).
         */
        hydrate({ initialColumns, members, sandbox, initialTelemetry }) {
            this.columns = deepClone(initialColumns || []);
            this.members = deepClone(members || []);
            if (sandbox) {
                this.sandbox = { ...this.sandbox, ...sandbox };
            }
            this.hydrated = true;

            if (this.telemetryLogs.length === 0) {
                const durationMs = initialTelemetry?.durationMs ?? 0;
                this.pushTelemetry({
                    status: 'HYDRATED',
                    badgeKey: 'telemetry.badges.hydrated',
                    textKey: 'telemetry.hydratedSummary',
                    detailKey: initialTelemetry?.durationMs !== undefined
                        ? 'telemetry.hydratedDetail'
                        : 'telemetry.hydratedFallbackDetail',
                    params: {
                        token: this.sandbox.token || 'SANDBOX',
                        durationMs,
                    },
                    badge: t('telemetry.badges.hydrated'),
                    text: t('telemetry.hydratedSummary'),
                    detail: initialTelemetry?.durationMs !== undefined
                        ? t('telemetry.hydratedDetail', { token: this.sandbox.token || 'SANDBOX', durationMs })
                        : t('telemetry.hydratedFallbackDetail', { token: this.sandbox.token || 'SANDBOX' }),
                    durationMs,
                    statusCode: 200,
                });
            }
        },

        pushTelemetry(entry) {
            this.telemetryLogs.unshift({
                id: `${Date.now()}-${Math.random().toString(36).slice(2, 7)}`,
                time: formatTime(),
                ...entry,
            });
            if (this.telemetryLogs.length > 25) {
                this.telemetryLogs.pop();
            }
        },

        addToast({ type = 'info', title, message, duration = 4200 }) {
            const id = `${Date.now()}-${Math.random().toString(36).slice(2, 6)}`;
            this.toasts.push({ id, type, title, message });
            if (this.toasts.length > 4) {
                this.toasts.shift();
            }
            if (duration > 0) {
                setTimeout(() => {
                    this.dismissToast(id);
                }, duration);
            }
        },

        dismissToast(id) {
            this.toasts = this.toasts.filter((t) => t.id !== id);
        },

        clearFilters() {
            this.filters.search = '';
            this.filters.type = 'all';
            this.filters.priority = 'all';
            this.filters.assigneeId = 'all';
        },

        toggleSimulateFailure() {
            this.simulateFailure = !this.simulateFailure;
            if (this.simulateFailure) {
                this.addToast({
                    type: 'warning',
                    title: t('toast.simFailureOnTitle'),
                    message: t('toast.simFailureOnMessage'),
                    duration: 4500,
                });
                this.pushTelemetry({
                    status: 'WARNING',
                    badgeKey: 'telemetry.badges.faultOn',
                    textKey: 'telemetry.faultOnText',
                    detailKey: 'telemetry.faultOnDetail',
                    badge: t('telemetry.badges.faultOn'),
                    text: t('telemetry.faultOnText'),
                    detail: t('telemetry.faultOnDetail'),
                    durationMs: 0,
                    statusCode: 500,
                });
            } else {
                this.addToast({
                    type: 'info',
                    title: t('toast.simFailureOffTitle'),
                    message: t('toast.simFailureOffMessage'),
                    duration: 3000,
                });
            }
        },

        openEditDrawer(issueId) {
            this.selectedIssueId = issueId;
            this.drawerMode = 'edit';
        },

        openCreateDrawer(columnId = null) {
            this.selectedIssueId = null;
            this.createDefaultColumnId = columnId || this.columns[0]?.id || null;
            this.drawerMode = 'create';
        },

        closeDrawer() {
            this.drawerMode = 'closed';
            this.selectedIssueId = null;
        },

        /**
         * Capture a deep snapshot immediately when drag starts, BEFORE vuedraggable mutates arrays.
         */
        capturePreDragSnapshot() {
            this.isDragging = true;
            this.preDragSnapshot = deepClone(this.columns);
        },

        finishDragging() {
            this.isDragging = false;
        },

        triggerRollbackFlash(issueId) {
            this.rollbackFlashIssueId = issueId;
            setTimeout(() => {
                if (this.rollbackFlashIssueId === issueId) {
                    this.rollbackFlashIssueId = null;
                }
            }, 1400);
        },

        triggerSyncedFlash(issueId) {
            this.syncedFlashIssueId = issueId;
            setTimeout(() => {
                if (this.syncedFlashIssueId === issueId) {
                    this.syncedFlashIssueId = null;
                }
            }, 950);
        },

        /**
         * Handle drop event from vuedraggable (Optimistic 0ms already reflected in DOM).
         * Synchronizes new fractional position silently via PATCH /kanban/issues/{id}/move.
         */
        async commitDragMove(targetColumnId, changeEvent) {
            const payload = changeEvent.added || changeEvent.moved;
            if (!payload || !payload.element) {
                return;
            }

            const movedIssue = payload.element;
            const newIndex = payload.newIndex;
            const snapshot = this.preDragSnapshot ? deepClone(this.preDragSnapshot) : deepClone(this.columns);
            this.preDragSnapshot = null;

            const targetCol = this.columns.find((c) => c.id === targetColumnId);
            if (!targetCol) {
                return;
            }

            // Instant 0ms local field alignment
            movedIssue.column_id = targetColumnId;

            const prevIssue = newIndex > 0 ? targetCol.issues[newIndex - 1] : null;
            const nextIssue = newIndex < targetCol.issues.length - 1 ? targetCol.issues[newIndex + 1] : null;

            // Optimistic local position preview (0ms)
            const prevNum = prevIssue ? parseFloat(prevIssue.position) : null;
            const nextNum = nextIssue ? parseFloat(nextIssue.position) : null;
            if (prevNum === null && nextNum === null) {
                movedIssue.position_display = '1000.00000';
            } else if (prevNum !== null && nextNum === null) {
                movedIssue.position_display = (prevNum + 1000).toFixed(5);
            } else if (prevNum === null && nextNum !== null) {
                movedIssue.position_display = (nextNum / 2).toFixed(5);
            } else {
                movedIssue.position_display = ((prevNum + nextNum) / 2).toFixed(5);
            }

            this.syncingIssueIds.push(movedIssue.id);
            const t0 = performance.now();

            try {
                const { data } = await axios.patch(`/kanban/issues/${movedIssue.id}/move`, {
                    target_column_id: targetColumnId,
                    prev_position: prevIssue ? prevIssue.position : null,
                    next_position: nextIssue ? nextIssue.position : null,
                    prev_issue_id: prevIssue ? prevIssue.id : null,
                    next_issue_id: nextIssue ? nextIssue.id : null,
                    simulate_failure: this.simulateFailure,
                });

                const clientMs = Math.round(performance.now() - t0);
                const serverMs = data?.meta?.duration_ms ?? clientMs;

                // Synchronize authoritative fractional position from Laravel
                if (data?.issue) {
                    this.patchIssueInState(data.issue);
                }

                // If backend triggered automatic column rebalancing (< 0.00001), sync all positions in that column
                if (data?.rebalanced && data?.rebalanced_positions) {
                    const map = data.rebalanced_positions;
                    const col = this.columns.find((c) => c.id === targetColumnId);
                    if (col) {
                        for (const item of col.issues) {
                            if (map[item.id]) {
                                item.position = map[item.id];
                                item.position_display = parseFloat(map[item.id]).toFixed(5);
                            }
                        }
                    }
                }

                this.triggerSyncedFlash(movedIssue.id);

                const posDisplay = data?.meta?.position_display || movedIssue.position_display;
                const targetColLabel = columnName(targetCol);
                this.pushTelemetry({
                    status: data?.rebalanced ? 'REBALANCED' : 'SYNCED',
                    badgeKey: data?.rebalanced ? 'telemetry.badges.rebalanced' : 'telemetry.badges.synced',
                    badge: data?.rebalanced ? t('telemetry.badges.rebalanced') : t('telemetry.badges.synced'),
                    text: `PATCH /kanban/issues/${movedIssue.id}/move | 200 OK (${serverMs}ms) | New Position: ${posDisplay}`,
                    detail: data?.rebalanced
                        ? t('telemetry.moveRebalancedDetail', { column: targetColLabel })
                        : t('telemetry.moveSyncedDetail', { code: movedIssue.ticket_code, column: targetColLabel }),
                    durationMs: serverMs,
                    statusCode: 200,
                });

                if (data?.rebalanced) {
                    this.addToast({
                        type: 'info',
                        title: t('toast.rebalancedTitle'),
                        message: t('toast.rebalancedMessage', { column: targetColLabel }),
                    });
                }
            } catch (error) {
                // ROLLBACK: Restore exact deep snapshot immediately!
                this.columns = snapshot;
                this.triggerRollbackFlash(movedIssue.id);

                const statusCode = error?.response?.status || 500;
                const serverMsg =
                    error?.response?.data?.message ||
                    t('toast.moveFallbackError', { ticket: movedIssue.ticket_code, code: statusCode });
                const serverMs = error?.response?.data?.meta?.duration_ms ?? Math.round(performance.now() - t0);

                this.pushTelemetry({
                    status: 'ROLLBACK',
                    badge: t('telemetry.badges.rollback', { code: statusCode }),
                    text: `PATCH /kanban/issues/${movedIssue.id}/move | ROLLBACK TRIGGERED (${statusCode}) (${serverMs}ms)`,
                    detail: serverMsg,
                    durationMs: serverMs,
                    statusCode,
                });

                this.addToast({
                    type: 'error',
                    title: t('toast.moveRollbackTitle', { code: statusCode }),
                    message: serverMsg,
                    duration: 5200,
                });
            } finally {
                this.syncingIssueIds = this.syncingIssueIds.filter((id) => id !== movedIssue.id);
            }
        },

        /**
         * Create a new issue via POST /kanban/issues.
         */
        async createIssue(formData) {
            this.isSubmittingForm = true;
            const t0 = performance.now();

            try {
                const { data } = await axios.post('/kanban/issues', {
                    ...formData,
                    simulate_failure: this.simulateFailure,
                });

                const issue = data.issue;
                const col = this.columns.find((c) => c.id === Number(issue.column_id));
                if (col) {
                    col.issues.push(issue);
                }

                this.closeDrawer();
                this.triggerSyncedFlash(issue.id);

                const serverMs = data?.meta?.duration_ms ?? Math.round(performance.now() - t0);
                const colLabel = col ? columnName(col) : 'board';
                this.pushTelemetry({
                    status: 'SYNCED',
                    badgeKey: 'telemetry.badges.created',
                    badge: t('telemetry.badges.created'),
                    text: `POST /kanban/issues | 201 Created (${serverMs}ms) | ${issue.ticket_code} @ ${issue.position_display}`,
                    detail: t('telemetry.createDetail', { title: issue.title, column: colLabel }),
                    durationMs: serverMs,
                    statusCode: 201,
                });

                this.addToast({
                    type: 'success',
                    title: t('toast.createSuccessTitle', { ticket: issue.ticket_code }),
                    message: t('toast.createSuccessMessage', { column: colLabel }),
                });

                return { ok: true, issue };
            } catch (error) {
                const statusCode = error?.response?.status || 500;
                const serverMsg = error?.response?.data?.message || t('toast.createFallbackError');
                const validationErrors = error?.response?.data?.errors || {};
                const serverMs = error?.response?.data?.meta?.duration_ms ?? Math.round(performance.now() - t0);

                this.pushTelemetry({
                    status: 'ROLLBACK',
                    badge: t('telemetry.badges.error', { code: statusCode }),
                    text: `POST /kanban/issues | FAILED (${statusCode}) (${serverMs}ms)`,
                    detail: serverMsg,
                    durationMs: serverMs,
                    statusCode,
                });

                this.addToast({
                    type: 'error',
                    title: t('toast.createErrorTitle', { code: statusCode }),
                    message: serverMsg,
                });

                return { ok: false, errors: validationErrors, message: serverMsg };
            } finally {
                this.isSubmittingForm = false;
            }
        },

        /**
         * Update issue details from Slide-Over Drawer with Optimistic UI + Rollback.
         */
        async updateIssue(issueId, formData) {
            const snapshot = deepClone(this.columns);
            this.isSubmittingForm = true;
            const t0 = performance.now();

            // Locate & mutate optimistically
            let sourceCol = null;
            let issueIndex = -1;
            let targetIssue = null;

            for (const col of this.columns) {
                const idx = col.issues.findIndex((i) => i.id === issueId);
                if (idx !== -1) {
                    sourceCol = col;
                    issueIndex = idx;
                    targetIssue = col.issues[idx];
                    break;
                }
            }

            if (!targetIssue) {
                this.isSubmittingForm = false;
                return { ok: false };
            }

            const newColumnId = Number(formData.column_id ?? targetIssue.column_id);
            const newAssigneeId = formData.assignee_id ? Number(formData.assignee_id) : null;
            const columnChanged = newColumnId !== Number(targetIssue.column_id);

            const optimisticIssue = {
                ...targetIssue,
                title: formData.title,
                description: formData.description || '',
                type: formData.type,
                priority: formData.priority,
                assignee_id: newAssigneeId,
                assignee: newAssigneeId ? this.memberMap[newAssigneeId] || null : null,
                column_id: newColumnId,
            };

            if (columnChanged) {
                sourceCol.issues.splice(issueIndex, 1);
                const destCol = this.columns.find((c) => c.id === newColumnId);
                if (destCol) {
                    destCol.issues.push(optimisticIssue);
                }
            } else {
                sourceCol.issues.splice(issueIndex, 1, optimisticIssue);
            }

            try {
                const { data } = await axios.patch(`/kanban/issues/${issueId}`, {
                    ...formData,
                    simulate_failure: this.simulateFailure,
                });

                if (data?.issue) {
                    this.patchIssueInState(data.issue);
                }

                this.closeDrawer();
                this.triggerSyncedFlash(issueId);

                const serverMs = data?.meta?.duration_ms ?? Math.round(performance.now() - t0);
                this.pushTelemetry({
                    status: 'SYNCED',
                    badgeKey: 'telemetry.badges.synced',
                    badge: t('telemetry.badges.synced'),
                    text: `PATCH /kanban/issues/${issueId} | 200 OK (${serverMs}ms) | ${optimisticIssue.ticket_code} updated`,
                    detail: data?.message || t('telemetry.updateFallbackDetail'),
                    durationMs: serverMs,
                    statusCode: 200,
                });

                this.addToast({
                    type: 'success',
                    title: t('toast.updateSuccessTitle', { ticket: optimisticIssue.ticket_code }),
                    message: t('toast.updateSuccessMessage'),
                });

                return { ok: true };
            } catch (error) {
                // Rollback to snapshot
                this.columns = snapshot;
                this.triggerRollbackFlash(issueId);

                const statusCode = error?.response?.status || 500;
                const serverMsg = error?.response?.data?.message || t('toast.updateFallbackError');
                const validationErrors = error?.response?.data?.errors || {};
                const serverMs = error?.response?.data?.meta?.duration_ms ?? Math.round(performance.now() - t0);

                this.pushTelemetry({
                    status: 'ROLLBACK',
                    badge: t('telemetry.badges.rollback', { code: statusCode }),
                    text: `PATCH /kanban/issues/${issueId} | ROLLBACK TRIGGERED (${statusCode}) (${serverMs}ms)`,
                    detail: serverMsg,
                    durationMs: serverMs,
                    statusCode,
                });

                this.addToast({
                    type: 'error',
                    title: t('toast.updateRollbackTitle', { code: statusCode }),
                    message: serverMsg,
                });

                return { ok: false, errors: validationErrors, message: serverMsg };
            } finally {
                this.isSubmittingForm = false;
            }
        },

        /**
         * Optimistic delete with automatic snapshot restore if backend fails.
         */
        async deleteIssue(issueId) {
            const snapshot = deepClone(this.columns);
            let ticketCode = `#${issueId}`;

            for (const col of this.columns) {
                const idx = col.issues.findIndex((i) => i.id === issueId);
                if (idx !== -1) {
                    ticketCode = col.issues[idx].ticket_code;
                    col.issues.splice(idx, 1);
                    break;
                }
            }

            this.closeDrawer();
            const t0 = performance.now();

            try {
                const { data } = await axios.delete(`/kanban/issues/${issueId}`, {
                    data: { simulate_failure: this.simulateFailure },
                });

                const serverMs = data?.meta?.duration_ms ?? Math.round(performance.now() - t0);
                this.pushTelemetry({
                    status: 'SYNCED',
                    badgeKey: 'telemetry.badges.deleted',
                    badge: t('telemetry.badges.deleted'),
                    text: `DELETE /kanban/issues/${issueId} | 200 OK (${serverMs}ms) | ${ticketCode} removed`,
                    detail: data?.message || t('telemetry.deleteFallbackDetail', { code: ticketCode }),
                    durationMs: serverMs,
                    statusCode: 200,
                });

                this.addToast({
                    type: 'info',
                    title: t('toast.deleteSuccessTitle', { ticket: ticketCode }),
                    message: t('toast.deleteSuccessMessage'),
                });

                return { ok: true };
            } catch (error) {
                this.columns = snapshot;
                this.triggerRollbackFlash(issueId);

                const statusCode = error?.response?.status || 500;
                const serverMsg = error?.response?.data?.message || t('toast.deleteFallbackError', { ticket: ticketCode });
                const serverMs = error?.response?.data?.meta?.duration_ms ?? Math.round(performance.now() - t0);

                this.pushTelemetry({
                    status: 'ROLLBACK',
                    badge: t('telemetry.badges.rollback', { code: statusCode }),
                    text: `DELETE /kanban/issues/${issueId} | ROLLBACK TRIGGERED (${statusCode}) (${serverMs}ms)`,
                    detail: serverMsg,
                    durationMs: serverMs,
                    statusCode,
                });

                this.addToast({
                    type: 'error',
                    title: t('toast.deleteRollbackTitle', { code: statusCode }),
                    message: serverMsg,
                });

                return { ok: false };
            }
        },

        /**
         * Reset sandbox demo back to pristine initial state.
         */
        async resetDemo() {
            if (this.isResetting) return;
            this.isResetting = true;
            const t0 = performance.now();

            try {
                const { data } = await axios.post('/kanban/reset');
                if (data?.columns) {
                    this.columns = deepClone(data.columns);
                }
                if (data?.members) {
                    this.members = deepClone(data.members);
                }
                this.clearFilters();
                this.closeDrawer();
                this.simulateFailure = false;

                const serverMs = data?.meta?.duration_ms ?? Math.round(performance.now() - t0);
                this.pushTelemetry({
                    status: 'HYDRATED',
                    badgeKey: 'telemetry.badges.demoReset',
                    detailKey: 'telemetry.resetDetail',
                    badge: t('telemetry.badges.demoReset'),
                    text: `POST /kanban/reset | 200 OK (${serverMs}ms) | Seeded ${data?.meta?.seeded ?? 10} issues`,
                    detail: t('telemetry.resetDetail'),
                    durationMs: serverMs,
                    statusCode: 200,
                });

                this.addToast({
                    type: 'success',
                    title: t('toast.resetSuccessTitle'),
                    message: t('toast.resetSuccessMessage'),
                });
            } catch (error) {
                const statusCode = error?.response?.status || 500;
                const serverMsg = error?.response?.data?.message || t('toast.resetFallbackError');
                const serverMs = error?.response?.data?.meta?.duration_ms ?? Math.round(performance.now() - t0);

                this.pushTelemetry({
                    status: 'ROLLBACK',
                    badge: statusCode === 429
                        ? t('telemetry.badges.cooldown')
                        : t('telemetry.badges.error', { code: statusCode }),
                    text: `POST /kanban/reset | HTTP ${statusCode} (${serverMs}ms)`,
                    detail: serverMsg,
                    durationMs: serverMs,
                    statusCode,
                });

                this.addToast({
                    type: 'warning',
                    title: statusCode === 429 ? t('toast.resetCooldownTitle') : t('toast.resetErrorTitle'),
                    message: serverMsg,
                });
            } finally {
                this.isResetting = false;
            }
        },

        patchIssueInState(serverIssue) {
            for (const col of this.columns) {
                const idx = col.issues.findIndex((i) => i.id === serverIssue.id);
                if (idx !== -1) {
                    if (col.id === serverIssue.column_id) {
                        col.issues.splice(idx, 1, { ...col.issues[idx], ...serverIssue });
                        return;
                    }
                    col.issues.splice(idx, 1);
                }
            }
            const destCol = this.columns.find((c) => c.id === serverIssue.column_id);
            if (destCol) {
                destCol.issues.push(serverIssue);
                destCol.issues.sort((a, b) => parseFloat(a.position) - parseFloat(b.position));
            }
        },
    },
});
