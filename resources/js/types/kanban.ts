export type Locale = 'id' | 'en';

export type IssueType = 'feature' | 'bug' | 'refactor';

export type IssuePriority = 'low' | 'medium' | 'high' | 'urgent';

export interface Member {
    id: number;
    name: string;
    role: string;
    initials: string;
    avatar_color: string;
}

export interface Issue {
    id: number;
    column_id: number;
    assignee_id: number | null;
    ticket_code: string;
    title: string;
    description: string;
    type: IssueType;
    priority: IssuePriority;
    position: string;
    position_display: string;
    assignee: Member | null;
    updated_at: string | null;
}

export interface Column {
    id: number;
    name: string;
    slug: string;
    sort_order: number;
    issues: Issue[];
}

export interface FilteredColumn extends Column {
    filteredIssues: Issue[];
}

export interface SandboxConfig {
    token: string;
    maxIssues: number;
    rebalanceThreshold: string;
    positionStep: string;
}

export interface InitialTelemetry {
    status: string;
    method: string;
    endpoint: string;
    statusCode: number;
    durationMs: number;
    summary: string;
    detail: string;
}

export type TelemetryStatus = 'HYDRATED' | 'SYNCED' | 'REBALANCED' | 'WARNING' | 'ROLLBACK';

export type TelemetryParams = Record<string, string | number>;

export interface TelemetryEventInput {
    status: TelemetryStatus;
    badgeKey?: string;
    textKey?: string;
    detailKey?: string;
    params?: TelemetryParams;
    badge: string;
    text: string;
    detail: string;
    durationMs: number;
    statusCode: number;
}

export interface TelemetryEvent extends TelemetryEventInput {
    id: string;
    time: string;
}

export type ToastType = 'success' | 'error' | 'warning' | 'info';

export interface ToastItem {
    id: string;
    type: ToastType;
    title: string;
    message: string;
}

export interface ToastInput {
    type?: ToastType;
    title: string;
    message: string;
    duration?: number;
}

export interface KanbanFilters {
    search: string;
    type: 'all' | IssueType;
    priority: 'all' | IssuePriority;
    assigneeId: string;
}

export type DrawerMode = 'closed' | 'edit' | 'create';

export interface IssueFormPayload {
    column_id: number;
    title: string;
    description: string;
    type: IssueType;
    priority: IssuePriority;
    assignee_id: number | null;
}

export type ValidationErrors = Record<string, string[]>;

export interface IssueMutationResult {
    ok: boolean;
    issue?: Issue;
    errors?: ValidationErrors;
    message?: string;
}

export interface DragChangeEvent {
    added?: {
        element: Issue;
        newIndex: number;
    };
    moved?: {
        element: Issue;
        oldIndex: number;
        newIndex: number;
    };
    removed?: {
        element: Issue;
        oldIndex: number;
    };
}

export interface BoardPageProps {
    initialColumns: Column[];
    members: Member[];
    sandbox: SandboxConfig;
    initialTelemetry?: InitialTelemetry | null;
}

export interface SharedPageProps {
    appName?: string;
    portfolioUrl?: string;
    locale?: Locale;
    [key: string]: unknown;
}

export interface ApiMeta {
    action?: string;
    status_code?: number;
    duration_ms?: number;
    position?: string;
    position_display?: string;
    queries_executed?: number;
    deleted?: number;
    seeded?: number;
    detail?: string;
}

export interface MoveIssueResponse {
    success: boolean;
    issue?: Issue;
    rebalanced?: boolean;
    rebalanced_positions?: Record<string, string> | null;
    meta?: ApiMeta;
}

export interface CreateIssueResponse {
    success: boolean;
    message?: string;
    issue: Issue;
    meta?: ApiMeta;
}

export interface UpdateIssueResponse {
    success: boolean;
    message?: string;
    issue?: Issue;
    meta?: ApiMeta;
}

export interface DeleteIssueResponse {
    success: boolean;
    message?: string;
    deleted_id: number;
    meta?: ApiMeta;
}

export interface ResetDemoResponse {
    success: boolean;
    message?: string;
    columns?: Column[];
    members?: Member[];
    sandbox?: SandboxConfig;
    meta?: ApiMeta;
}

export interface ApiErrorPayload {
    success?: boolean;
    simulated?: boolean;
    message?: string;
    errors?: ValidationErrors;
    retry_after?: number;
    meta?: ApiMeta;
}
