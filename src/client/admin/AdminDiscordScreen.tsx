import { useCallback, useEffect, useMemo, useRef, useState, type ChangeEvent } from 'react';
import {
    Alert,
    Badge,
    Button,
    Card,
    CopyOnClick,
    Input,
    Label,
    PageContentBlock,
    PageHeading,
    Select,
    Switch,
    Table,
    TextArea,
    toast,
    httpErrorToHuman,
    type ScreenComponentProps,
    type SelectValue,
    type TableColumn,
} from '@pterodactyl/sdk';
import {
    applyUpdate,
    checkForUpdates,
    deleteAdminLink,
    fetchAdminOverview,
    fetchAdminUsers,
    fetchUpdateStatus,
    linkAdminUser,
    saveAdminSettings,
    setAutoUpdate,
    unlinkAdminUser,
    type AdminLinkRow,
    type AdminOverview,
    type AdminSettings,
    type AdminUserRow,
    type UpdateStatus,
} from '../api';
import {
    formatDateTime,
    formatDiscordId,
    formatGuildIds,
    formatUserLabel,
    parseDiscordIdInput,
    parseGuildIds,
} from '../format.js';

interface FormState {
    enabled: boolean;
    loginTrigger: 'button' | 'auto';
    allowRegistration: boolean;
    requireVerifiedEmail: boolean;
    allowLinkFlow: boolean;
    guildIdsText: string;
    autoUpdate: boolean;
}

function toFormState(settings: AdminSettings): FormState {
    return {
        enabled: settings.enabled,
        loginTrigger: settings.login_trigger === 'auto' ? 'auto' : 'button',
        allowRegistration: settings.allow_registration,
        requireVerifiedEmail: settings.require_verified_email,
        allowLinkFlow: settings.allow_link_flow,
        guildIdsText: formatGuildIds(settings.allowed_guild_ids),
        autoUpdate: settings.auto_update === true,
    };
}

function EnvBadge({ configured }: { configured: boolean }) {
    return (
        <Badge tone={configured ? 'success' : 'danger'} variant='soft'>
            {configured ? '設定済み' : '未設定'}
        </Badge>
    );
}

/**
 * /panel/discord-auth — root-admin settings page for the Discord Auth extension.
 */
export default function AdminDiscordScreen(_props: ScreenComponentProps) {
    const [overview, setOverview] = useState<AdminOverview | null>(null);
    const [form, setForm] = useState<FormState | null>(null);
    const [loadError, setLoadError] = useState<string | null>(null);
    const [formError, setFormError] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);
    const [deletingId, setDeletingId] = useState<string | null>(null);

    // "アップデート" card: GitHub Releases status, manual check / one-click apply.
    const [updateStatus, setUpdateStatus] = useState<UpdateStatus | null>(null);
    const [updateBusy, setUpdateBusy] = useState<'check' | 'apply' | 'auto' | null>(null);
    const [updateLoadError, setUpdateLoadError] = useState<string | null>(null);

    // "ユーザー連携" card: user search, selected user and the Discord ID form.
    const [userQuery, setUserQuery] = useState('');
    const [userResults, setUserResults] = useState<AdminUserRow[]>([]);
    const [userTotal, setUserTotal] = useState(0);
    const [usersLoading, setUsersLoading] = useState(false);
    const [usersError, setUsersError] = useState<string | null>(null);
    const [selectedUser, setSelectedUser] = useState<AdminUserRow | null>(null);
    const [discordIdInput, setDiscordIdInput] = useState('');
    const [linkError, setLinkError] = useState<string | null>(null);
    const [linking, setLinking] = useState(false);
    const [unlinkingUser, setUnlinkingUser] = useState(false);
    const userRequestSeq = useRef(0);
    const knownUsers = useRef(new Map<string, AdminUserRow>());

    const load = useCallback(async () => {
        try {
            const next = await fetchAdminOverview();
            setOverview(next);
            setForm(toFormState(next.settings));
            setLoadError(null);
        } catch (cause) {
            setLoadError(httpErrorToHuman(cause));
        }
    }, []);

    useEffect(() => {
        void load();
    }, [load]);

    const loadUpdate = useCallback(async () => {
        try {
            setUpdateStatus(await fetchUpdateStatus());
            setUpdateLoadError(null);
        } catch (cause) {
            setUpdateLoadError(httpErrorToHuman(cause));
        }
    }, []);

    useEffect(() => {
        void loadUpdate();
    }, [loadUpdate]);

    const onCheckUpdates = async () => {
        setUpdateBusy('check');
        try {
            const next = await checkForUpdates();
            setUpdateStatus(next);
            setUpdateLoadError(null);
            if (next.update_available && next.latest_version) {
                toast.success(`新しいバージョン v${next.latest_version} が見つかりました。「今すぐ更新」から更新できます。`);
            } else {
                toast.success('最新バージョンを使用しています。');
            }
        } catch (cause) {
            toast.error(httpErrorToHuman(cause));
            await loadUpdate();
        } finally {
            setUpdateBusy(null);
        }
    };

    const onApplyUpdate = async () => {
        const target = updateStatus?.latest_version;
        if (!target) return;
        if (
            !window.confirm(
                `v${target} に更新しますか？\nGitHub Releases からパッケージと SHA256SUMS.txt を取得し、SHA-256 が完全一致した場合だけ上書きします。更新後はページをフルリロードしてください。`,
            )
        ) {
            return;
        }

        setUpdateBusy('apply');
        try {
            const next = await applyUpdate();
            setUpdateStatus(next);
            setUpdateLoadError(null);
            toast.success(`v${next.last_update_version ?? target} に更新しました。ページをフルリロードして新しい画面を読み込んでください。`);
        } catch (cause) {
            toast.error(httpErrorToHuman(cause));
            await loadUpdate();
        } finally {
            setUpdateBusy(null);
        }
    };

    const onToggleAutoUpdate = async (checked: boolean) => {
        setUpdateBusy('auto');
        try {
            const next = await setAutoUpdate(checked);
            setUpdateStatus(next);
            setForm((current) => (current === null ? current : { ...current, autoUpdate: next.auto_update }));
            toast.success(
                next.auto_update
                    ? '自動アップデートを有効にしました（毎日1回チェックし、新しければ更新します）。'
                    : '自動アップデートを無効にしました（毎日の確認と手動更新は引き続き使えます）。',
            );
        } catch (cause) {
            toast.error(httpErrorToHuman(cause));
            await loadUpdate();
        } finally {
            setUpdateBusy(null);
        }
    };

    const loadUsers = useCallback(async (search: string) => {
        const seq = ++userRequestSeq.current;
        setUsersLoading(true);
        try {
            const response = await fetchAdminUsers(search);
            if (seq !== userRequestSeq.current) return;

            response.users.forEach((user) => knownUsers.current.set(user.uuid, user));
            setUserResults(response.users);
            setUserTotal(response.total);
            setUsersError(null);
            setSelectedUser((current) => {
                if (current === null) return null;
                const fresh = response.users.find((user) => user.uuid === current.uuid);
                if (fresh === undefined) return current;
                knownUsers.current.set(fresh.uuid, fresh);
                return fresh;
            });
        } catch (cause) {
            if (seq !== userRequestSeq.current) return;
            setUsersError(httpErrorToHuman(cause));
        } finally {
            if (seq === userRequestSeq.current) setUsersLoading(false);
        }
    }, []);

    // Debounced text search driven by the Select's onSearchChange ('' reloads the first page).
    useEffect(() => {
        const handle = window.setTimeout(
            () => {
                void loadUsers(userQuery);
            },
            userQuery === '' ? 0 : 250,
        );

        return () => window.clearTimeout(handle);
    }, [userQuery, loadUsers]);

    const userOptions = useMemo(() => {
        const rows = [...userResults];
        if (selectedUser !== null && !rows.some((user) => user.uuid === selectedUser.uuid)) {
            rows.unshift(selectedUser);
        }

        return rows.map((user) => {
            const label = formatUserLabel(user);

            return { value: user.uuid, label, textLabel: label };
        });
    }, [userResults, selectedUser]);

    const onSave = async () => {
        if (!form) return;
        setFormError(null);

        const parsed = parseGuildIds(form.guildIdsText);
        if (parsed.invalid.length > 0) {
            setFormError(
                `Guild ID は17〜20桁の数字で入力してください（問題のある値: ${parsed.invalid.slice(0, 3).join(', ')}${parsed.invalid.length > 3 ? ' など' : ''}）。`,
            );
            return;
        }

        const settings: AdminSettings = {
            enabled: form.enabled,
            login_trigger: form.loginTrigger,
            allow_registration: form.allowRegistration,
            require_verified_email: form.requireVerifiedEmail,
            allow_link_flow: form.allowLinkFlow,
            allowed_guild_ids: parsed.valid,
            auto_update: form.autoUpdate,
        };

        setSaving(true);
        try {
            await saveAdminSettings(settings);
            toast.success('Discord 認証の設定を保存しました');
            await load();
        } catch (cause) {
            toast.error(httpErrorToHuman(cause));
        } finally {
            setSaving(false);
        }
    };

    const onDeleteLink = useCallback(
        async (row: AdminLinkRow) => {
            const userLabel = row.user ? `${row.user.username}（${row.user.email}）` : '不明なユーザー';
            const discordLabel = row.discord_username ? `${row.discord_username}（${row.discord_id}）` : row.discord_id;

            if (!window.confirm(`${userLabel} と Discord アカウント ${discordLabel} の連携を解除しますか？`)) {
                return;
            }

            setDeletingId(row.discord_id);
            try {
                await deleteAdminLink(row.discord_id);
                setSelectedUser((current) => {
                    if (current === null || current.discord?.discord_id !== row.discord_id) return current;
                    const updated: AdminUserRow = { ...current, discord: null };
                    knownUsers.current.set(updated.uuid, updated);
                    return updated;
                });
                toast.success('Discord 連携を解除しました');
                await Promise.all([load(), loadUsers(userQuery)]);
            } catch (cause) {
                toast.error(httpErrorToHuman(cause));
            } finally {
                setDeletingId(null);
            }
        },
        [load, loadUsers, userQuery],
    );

    const onPickLinkRow = useCallback((row: AdminLinkRow) => {
        if (row.user === null) return;
        const picked: AdminUserRow = {
            id: row.user.id,
            uuid: row.user.uuid,
            username: row.user.username,
            email: row.user.email,
            name: '',
            root_admin: row.user.root_admin,
            discord: {
                discord_id: row.discord_id,
                discord_username: row.discord_username,
                linked_at: row.linked_at,
                updated_at: row.updated_at ?? null,
            },
        };
        knownUsers.current.set(picked.uuid, picked);
        setSelectedUser(picked);
        setDiscordIdInput('');
        setLinkError(null);
    }, []);

    const onSelectUser = (value: SelectValue) => {
        const uuid = String(value);
        const found = knownUsers.current.get(uuid) ?? userResults.find((user) => user.uuid === uuid) ?? null;
        if (found === null) return;

        setSelectedUser(found);
        setDiscordIdInput('');
        setLinkError(null);
    };

    const onLinkUser = async () => {
        if (selectedUser === null) {
            setLinkError('連携するユーザーを選択してください。');
            return;
        }

        setLinkError(null);
        const parsed = parseDiscordIdInput(discordIdInput);
        if (!parsed.valid) {
            setLinkError(parsed.error);
            return;
        }

        const current = selectedUser.discord;
        if (current !== null && current.discord_id === parsed.value) {
            toast.message('同じ Discord ID がすでに連携されています。');
            return;
        }

        if (current !== null) {
            const currentLabel = current.discord_username
                ? `@${current.discord_username}（${current.discord_id}）`
                : current.discord_id;
            if (
                !window.confirm(
                    `${formatUserLabel(selectedUser)} の Discord 連携（${currentLabel}）を Discord ID ${parsed.value} に上書きしますか？ 元の Discord アカウントではログインできなくなります。`,
                )
            ) {
                return;
            }
        }

        setLinking(true);
        try {
            const result = await linkAdminUser(selectedUser.uuid, parsed.value);
            const updated: AdminUserRow = {
                ...selectedUser,
                discord: {
                    discord_id: result.link.discord_id,
                    discord_username: result.link.discord_username,
                    linked_at: result.link.linked_at,
                    updated_at: result.link.updated_at ?? null,
                },
            };
            knownUsers.current.set(updated.uuid, updated);
            setSelectedUser(updated);
            setDiscordIdInput('');
            toast.success(
                current === null
                    ? `${updated.username} を Discord ID ${result.link.discord_id} に連携しました。`
                    : `${updated.username} の Discord 連携を Discord ID ${result.link.discord_id} に更新しました。`,
            );
            await Promise.all([load(), loadUsers(userQuery)]);
        } catch (cause) {
            const message = httpErrorToHuman(cause);
            setLinkError(message);
            toast.error(message);
        } finally {
            setLinking(false);
        }
    };

    const onUnlinkUser = async () => {
        if (selectedUser === null || selectedUser.discord === null) return;

        if (!window.confirm(`${formatUserLabel(selectedUser)} の Discord 連携（Discord ID: ${selectedUser.discord.discord_id}）を解除しますか？`)) {
            return;
        }

        setUnlinkingUser(true);
        setLinkError(null);
        try {
            await unlinkAdminUser(selectedUser.uuid);
            const updated: AdminUserRow = { ...selectedUser, discord: null };
            knownUsers.current.set(updated.uuid, updated);
            setSelectedUser(updated);
            toast.success(`${updated.username} の Discord 連携を解除しました。`);
            await Promise.all([load(), loadUsers(userQuery)]);
        } catch (cause) {
            const message = httpErrorToHuman(cause);
            setLinkError(message);
            toast.error(message);
        } finally {
            setUnlinkingUser(false);
        }
    };

    const columns = useMemo<TableColumn<AdminLinkRow>[]>(
        () => [
            {
                id: 'user',
                label: 'Pterodactyl ユーザー',
                cell: (row) =>
                    row.user ? (
                        <div>
                            <div style={{ fontWeight: 600 }}>
                                {row.user.username}
                                {row.user.root_admin && (
                                    <span style={{ marginLeft: '0.4rem' }}>
                                        <Badge tone='warning' variant='soft'>
                                            管理者
                                        </Badge>
                                    </span>
                                )}
                            </div>
                            <div style={{ fontSize: '0.8rem', opacity: 0.75 }}>{row.user.email}</div>
                        </div>
                    ) : (
                        <span style={{ opacity: 0.7 }}>（削除済みユーザー）</span>
                    ),
            },
            {
                id: 'discord',
                label: 'Discord アカウント',
                cell: (row) => (
                    <div>
                        <div style={{ fontWeight: 600 }}>{row.discord_username ? `@${row.discord_username}` : '—'}</div>
                        <div style={{ fontSize: '0.8rem', opacity: 0.75, fontFamily: 'ui-monospace, monospace' }}>
                            {formatDiscordId(row.discord_id)}
                        </div>
                    </div>
                ),
            },
            {
                id: 'linked_at',
                label: '連携日時',
                cell: (row) => <span>{formatDateTime(row.linked_at)}</span>,
            },
            {
                id: 'actions',
                label: '',
                cell: (row) => (
                    <div style={{ display: 'flex', gap: '0.4rem', flexWrap: 'wrap' }}>
                        {row.user !== null && (
                            <Button size='small' isSecondary onClick={() => onPickLinkRow(row)}>
                                このユーザーを選択
                            </Button>
                        )}
                        <Button
                            color='red'
                            isSecondary
                            size='small'
                            isLoading={deletingId === row.discord_id}
                            onClick={() => void onDeleteLink(row)}
                        >
                            連携解除
                        </Button>
                    </div>
                ),
            },
        ],
        [deletingId, onDeleteLink, onPickLinkRow],
    );

    return (
        <PageContentBlock title='Discord 認証'>
            <PageHeading
                title='Discord 認証'
                description='Discord OAuth2 ログインの設定、リダイレクト URL の確認、連携済みユーザーの管理を行います。シークレットは .env にのみ保存され、この画面には表示されません。'
            />

            {updateStatus?.update_available && updateStatus.latest_version && (
                <div style={{ marginBottom: '1rem' }}>
                    <Alert type='info' title={`新しいバージョン v${updateStatus.latest_version} が利用可能です`}>
                        <p style={{ margin: '0 0 0.75rem' }}>
                            現在 v{updateStatus.current_version} を使用しています。「今すぐ更新」を押すと、GitHub Releases から取得したパッケージの SHA-256
                            を検証してから上書き更新します。
                        </p>
                        <Button
                            color='primary'
                            size='small'
                            isLoading={updateBusy === 'apply'}
                            disabled={updateBusy !== null}
                            onClick={() => void onApplyUpdate()}
                        >
                            今すぐ更新（v{updateStatus.latest_version}）
                        </Button>
                    </Alert>
                </div>
            )}

            <div style={{ marginBottom: '1rem' }}>
                <Card title='アップデート'>
                    {updateLoadError && (
                        <Alert type='warning' title='アップデート情報を読み込めませんでした'>
                            <p style={{ margin: '0 0 0.5rem' }}>{updateLoadError}</p>
                            <Button size='small' isSecondary onClick={() => void loadUpdate()}>
                                再読み込み
                            </Button>
                        </Alert>
                    )}

                    {updateStatus === null && updateLoadError === null && (
                        <div style={{ minHeight: '4rem' }} />
                    )}

                    {updateStatus && (
                        <div style={{ display: 'grid', gap: '0.75rem' }}>
                            <div style={{ display: 'flex', alignItems: 'center', gap: '0.5rem', flexWrap: 'wrap' }}>
                                <span>
                                    現在のバージョン: <strong>v{updateStatus.current_version}</strong>
                                </span>
                                {updateStatus.latest_version && (
                                    <Badge tone={updateStatus.update_available ? 'warning' : 'success'} variant='soft'>
                                        {updateStatus.update_available
                                            ? `最新: v${updateStatus.latest_version}（更新可能）`
                                            : `最新: v${updateStatus.latest_version}`}
                                    </Badge>
                                )}
                                <Badge tone={updateStatus.auto_update ? 'info' : 'neutral'} variant='soft'>
                                    {updateStatus.auto_update ? '自動アップデート ON' : '自動アップデート OFF'}
                                </Badge>
                            </div>

                            <div style={{ fontSize: '0.85rem', opacity: 0.85 }}>
                                最終チェック: {formatDateTime(updateStatus.checked_at)}
                                {updateStatus.release_url && (
                                    <>
                                        {' ・ '}
                                        <a
                                            href={updateStatus.release_url}
                                            target='_blank'
                                            rel='noopener noreferrer'
                                            style={{ color: 'inherit', textDecoration: 'underline' }}
                                        >
                                            GitHub のリリースページ
                                        </a>
                                    </>
                                )}
                            </div>

                            {updateStatus.check_error && (
                                <Alert type='warning' title='最新バージョンを確認できませんでした'>
                                    {updateStatus.check_error}
                                </Alert>
                            )}

                            {updateStatus.last_update_error && (
                                <Alert type='danger' title='前回の更新に失敗しました'>
                                    {updateStatus.last_update_error}
                                </Alert>
                            )}

                            {updateStatus.last_update_version && !updateStatus.last_update_error && (
                                <p style={{ margin: 0, fontSize: '0.85rem', opacity: 0.85 }}>
                                    最終更新: v{updateStatus.last_update_version}（{formatDateTime(updateStatus.last_update_at)}）
                                </p>
                            )}

                            <div style={{ display: 'flex', gap: '0.5rem', flexWrap: 'wrap' }}>
                                <Button
                                    size='small'
                                    isSecondary
                                    isLoading={updateBusy === 'check'}
                                    disabled={updateBusy !== null}
                                    onClick={() => void onCheckUpdates()}
                                >
                                    今すぐ確認
                                </Button>
                                {updateStatus.update_available && updateStatus.latest_version && (
                                    <Button
                                        color='primary'
                                        size='small'
                                        isLoading={updateBusy === 'apply'}
                                        disabled={updateBusy !== null}
                                        onClick={() => void onApplyUpdate()}
                                    >
                                        今すぐ更新（v{updateStatus.latest_version}）
                                    </Button>
                                )}
                            </div>

                            <Switch
                                checked={updateStatus.auto_update}
                                disabled={updateBusy === 'auto'}
                                onChange={(checked) => void onToggleAutoUpdate(checked)}
                                label='自動アップデートを有効にする'
                                description='ON にすると毎日1回 GitHub Releases の最新版を確認し、新しいバージョンがあれば SHA-256 を検証してから自動で上書き更新します（既定 OFF）。OFF でも毎日の確認と管理画面での通知は行われ、「今すぐ更新」から手動で更新できます。'
                            />

                            <p style={{ margin: 0, fontSize: '0.8rem', opacity: 0.75 }}>
                                更新パッケージは yuushi-labs/Pterodactyl-discord-auth の GitHub Releases からのみ取得し、SHA256SUMS.txt の SHA-256
                                と完全一致した場合だけインストールします。更新後はブラウザをフルリロードしてください。
                            </p>
                        </div>
                    )}
                </Card>
            </div>

            {loadError && (
                <div style={{ marginBottom: '1rem' }}>
                    <Alert type='danger' title='設定を読み込めませんでした'>
                        <p style={{ margin: '0 0 0.75rem' }}>{loadError}</p>
                        <Button size='small' isSecondary onClick={() => void load()}>
                            再読み込み
                        </Button>
                    </Alert>
                </div>
            )}

            {overview === null && loadError === null && (
                <Card loading>
                    <div style={{ minHeight: '8rem' }} />
                </Card>
            )}

            {overview && form && (
                <>
                    {!overview.environment.configured && (
                        <div style={{ marginBottom: '1rem' }}>
                            <Alert type='warning' title='Discord OAuth2 の認証情報が .env に設定されていません'>
                                パネルの .env に <code>DISCORD_CLIENT_ID</code> と <code>DISCORD_CLIENT_SECRET</code>{' '}
                                を追加してください。設定を変更した後は、キャッシュを使っている場合は設定キャッシュをクリアしてください。
                            </Alert>
                        </div>
                    )}

                    <div style={{ display: 'grid', gap: '1rem', marginBottom: '1rem' }}>
                        <Card title='環境変数の状態（.env）'>
                            <div style={{ display: 'grid', gap: '0.5rem' }}>
                                <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: '1rem' }}>
                                    <code>DISCORD_CLIENT_ID</code>
                                    <EnvBadge configured={overview.environment.client_id} />
                                </div>
                                <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: '1rem' }}>
                                    <code>DISCORD_CLIENT_SECRET</code>
                                    <EnvBadge configured={overview.environment.client_secret} />
                                </div>
                                <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: '1rem' }}>
                                    <code>DISCORD_REDIRECT_URI</code>
                                    <Badge tone={overview.environment.redirect_uri_override ? 'info' : 'neutral'} variant='soft'>
                                        {overview.environment.redirect_uri_override ? '上書きあり' : '自動生成を使用'}
                                    </Badge>
                                </div>
                            </div>
                        </Card>

                        <Card title='Discord Developer Portal に登録する Redirect URI'>
                            <p style={{ marginTop: 0, fontSize: '0.9rem', opacity: 0.85 }}>
                                下の URL をクリックしてコピーし、Discord Developer Portal の該当アプリケーションの「OAuth2」→「Redirects」にそのまま登録してください。
                                要求スコープは <code>identify</code>・<code>email</code>（許可サーバーを設定した場合は <code>guilds</code> も）です。
                            </p>
                            <CopyOnClick text={overview.redirect_uri}>
                                <code
                                    style={{
                                        display: 'block',
                                        padding: '0.65rem 0.75rem',
                                        borderRadius: '6px',
                                        border: '1px solid var(--border, #334155)',
                                        background: 'var(--input, rgba(127,127,127,0.08))',
                                        fontFamily: 'ui-monospace, monospace',
                                        fontSize: '0.85rem',
                                        wordBreak: 'break-all',
                                        cursor: 'pointer',
                                    }}
                                >
                                    {overview.redirect_uri}
                                </code>
                            </CopyOnClick>
                        </Card>
                    </div>

                    <div style={{ marginBottom: '1rem' }}>
                        <Card
                            title='ログイン設定'
                            actions={
                                <Button color='primary' size='small' isLoading={saving} onClick={() => void onSave()}>
                                    設定を保存
                                </Button>
                            }
                        >
                            <div style={{ display: 'grid', gap: '1rem' }}>
                                <Switch
                                    checked={form.enabled}
                                    onChange={(checked) => setForm({ ...form, enabled: checked })}
                                    label='Discord ログインを有効にする'
                                    description='OFF にすると、Discord でのログイン・連携・コールバックがすべて停止します。'
                                />

                                <div>
                                    <Label htmlFor='discord-auth-login-trigger'>ログイン画面での表示方法</Label>
                                    <Select
                                        id='discord-auth-login-trigger'
                                        value={form.loginTrigger}
                                        options={[
                                            { value: 'button', label: 'ログイン画面に「Discord でログイン」ボタンを表示する' },
                                            { value: 'auto', label: 'ログイン画面を開くと自動で Discord 認証へ移動する' },
                                        ]}
                                        onChange={(value) =>
                                            setForm({ ...form, loginTrigger: value === 'auto' ? 'auto' : 'button' })
                                        }
                                    />
                                </div>

                                <Switch
                                    checked={form.allowRegistration}
                                    onChange={(checked) => setForm({ ...form, allowRegistration: checked })}
                                    label='未連携の Discord アカウントの新規登録を許可する'
                                    description='ON の場合、連携されていない Discord アカウントでログインすると、新しい Pterodactyl ユーザー（管理者権限なしの一般ユーザー）を自動作成します。'
                                />

                                <Switch
                                    checked={form.requireVerifiedEmail}
                                    onChange={(checked) => setForm({ ...form, requireVerifiedEmail: checked })}
                                    label='新規登録には Discord のメール認証済みを必須にする'
                                    description='ON の場合、Discord 側でメールアドレスが認証済み（verified）のアカウントだけを自動登録します。'
                                />

                                <Switch
                                    checked={form.allowLinkFlow}
                                    onChange={(checked) => setForm({ ...form, allowLinkFlow: checked })}
                                    label='未連携時の Pterodactyl アカウント連携画面を許可する'
                                    description='ON の場合、連携されていない Discord アカウントでログインしようとすると、既存の Pterodactyl アカウントでログインして連携する画面を表示します。'
                                />

                                <div>
                                    <Label htmlFor='discord-auth-guild-ids'>許可する Discord サーバー（Guild ID）</Label>
                                    <TextArea
                                        id='discord-auth-guild-ids'
                                        rows={4}
                                        value={form.guildIdsText}
                                        placeholder={'例:\n123456789012345678'}
                                        onChange={(event) => setForm({ ...form, guildIdsText: event.target.value })}
                                    />
                                    <p style={{ margin: '0.35rem 0 0', fontSize: '0.8rem', opacity: 0.75 }}>
                                        1行に1つ、17〜20桁の Guild ID を入力します（最大10件）。空欄ならすべての Discord サーバーを許可します。1つ以上入力すると、
                                        そのサーバーに参加している Discord アカウントだけがログインできます。
                                    </p>
                                </div>

                                {formError && <Alert type='danger'>{formError}</Alert>}

                                <div>
                                    <Button color='primary' isLoading={saving} onClick={() => void onSave()}>
                                        設定を保存
                                    </Button>
                                </div>
                            </div>
                        </Card>
                    </div>

                    <div style={{ marginBottom: '1rem' }}>
                        <Card title='ユーザー連携'>
                            <p style={{ marginTop: 0, fontSize: '0.9rem', opacity: 0.85 }}>
                                連携したい Pterodactyl ユーザーを検索して選び、そのユーザーに紐づける Discord ユーザー ID（17〜20桁の数字）を入力します。
                                すでに別の Discord ID が連携されているユーザーでは、確認のうえ上書きできます。
                            </p>

                            <div style={{ display: 'grid', gap: '1rem' }}>
                                <div>
                                    <Label htmlFor='discord-auth-user-select'>
                                        Pterodactyl ユーザー（ユーザー名・メール・名前で検索）
                                    </Label>
                                    <Select
                                        id='discord-auth-user-select'
                                        value={selectedUser?.uuid ?? null}
                                        options={userOptions}
                                        placeholder='ユーザーを検索して選択…'
                                        emptyMessage={usersLoading ? '検索中…' : '該当するユーザーが見つかりません。'}
                                        hasError={usersError !== null}
                                        disabled={linking || unlinkingUser}
                                        onSearchChange={setUserQuery}
                                        onChange={onSelectUser}
                                    />
                                    {usersError && (
                                        <p style={{ margin: '0.35rem 0 0', fontSize: '0.8rem', color: 'var(--destructive, #ef4444)' }}>
                                            {usersError}
                                        </p>
                                    )}
                                    {!usersError && userTotal > userResults.length && (
                                        <p style={{ margin: '0.35rem 0 0', fontSize: '0.8rem', opacity: 0.7 }}>
                                            先頭 {userResults.length} 件を表示しています（全 {userTotal} 件）。名前・ユーザー名・メールアドレスで絞り込んでください。
                                        </p>
                                    )}
                                </div>

                                {selectedUser && (
                                    <div
                                        style={{
                                            display: 'grid',
                                            gap: '0.35rem',
                                            padding: '0.75rem',
                                            borderRadius: '6px',
                                            border: '1px solid var(--border, #334155)',
                                            background: 'var(--input, rgba(127,127,127,0.08))',
                                        }}
                                    >
                                        <div style={{ display: 'flex', alignItems: 'center', gap: '0.5rem', flexWrap: 'wrap' }}>
                                            <strong>{selectedUser.username}</strong>
                                            {selectedUser.root_admin && (
                                                <Badge tone='warning' variant='soft'>
                                                    管理者
                                                </Badge>
                                            )}
                                            <span style={{ fontSize: '0.8rem', opacity: 0.75 }}>{selectedUser.email}</span>
                                            {selectedUser.name !== '' && (
                                                <span style={{ fontSize: '0.8rem', opacity: 0.75 }}>{selectedUser.name}</span>
                                            )}
                                        </div>
                                        {selectedUser.discord ? (
                                            <div
                                                style={{
                                                    display: 'flex',
                                                    alignItems: 'center',
                                                    gap: '0.5rem',
                                                    flexWrap: 'wrap',
                                                    fontSize: '0.85rem',
                                                }}
                                            >
                                                <Badge tone='success' variant='soft'>
                                                    連携済み
                                                </Badge>
                                                <span style={{ fontWeight: 600 }}>
                                                    {selectedUser.discord.discord_username
                                                        ? `@${selectedUser.discord.discord_username}`
                                                        : 'Discord アカウント'}
                                                </span>
                                                <span style={{ fontFamily: 'ui-monospace, monospace' }}>
                                                    {selectedUser.discord.discord_id}
                                                </span>
                                                <span style={{ opacity: 0.75 }}>
                                                    連携日時: {formatDateTime(selectedUser.discord.linked_at)}
                                                </span>
                                                {selectedUser.discord.updated_at &&
                                                    selectedUser.discord.updated_at !== selectedUser.discord.linked_at && (
                                                        <span style={{ opacity: 0.75 }}>
                                                            更新日時: {formatDateTime(selectedUser.discord.updated_at)}
                                                        </span>
                                                    )}
                                            </div>
                                        ) : (
                                            <div>
                                                <Badge tone='neutral' variant='soft'>
                                                    未連携
                                                </Badge>
                                            </div>
                                        )}
                                    </div>
                                )}

                                {selectedUser && (
                                    <>
                                        <div>
                                            <Label htmlFor='discord-auth-discord-id'>Discord ユーザー ID</Label>
                                            <Input
                                                id='discord-auth-discord-id'
                                                type='text'
                                                inputMode='numeric'
                                                autoComplete='off'
                                                spellCheck={false}
                                                placeholder={
                                                    selectedUser.discord
                                                        ? `新しい Discord ID（現在: ${selectedUser.discord.discord_id}）`
                                                        : '例: 123456789012345678'
                                                }
                                                value={discordIdInput}
                                                $hasError={linkError !== null}
                                                disabled={linking || unlinkingUser}
                                                onChange={(event: ChangeEvent<HTMLInputElement>) => {
                                                    setDiscordIdInput(event.target.value);
                                                    if (linkError !== null) setLinkError(null);
                                                }}
                                            />
                                            <p style={{ margin: '0.35rem 0 0', fontSize: '0.8rem', opacity: 0.75 }}>
                                                17〜20桁の数字（Snowflake）。
                                                {selectedUser.discord
                                                    ? '入力した Discord ID で現在の連携を上書きします（元の Discord アカウントではログインできなくなります）。'
                                                    : '連携すると、その Discord アカウントですぐに Discord ログインできるようになります。'}
                                            </p>
                                        </div>

                                        {linkError && <Alert type='danger'>{linkError}</Alert>}

                                        <div style={{ display: 'flex', gap: '0.75rem', flexWrap: 'wrap' }}>
                                            <Button
                                                color='primary'
                                                isLoading={linking}
                                                disabled={unlinkingUser}
                                                onClick={() => void onLinkUser()}
                                            >
                                                {selectedUser.discord ? '連携を更新する' : '連携する'}
                                            </Button>
                                            {selectedUser.discord && (
                                                <Button
                                                    color='red'
                                                    isSecondary
                                                    isLoading={unlinkingUser}
                                                    disabled={linking}
                                                    onClick={() => void onUnlinkUser()}
                                                >
                                                    連携解除
                                                </Button>
                                            )}
                                        </div>
                                    </>
                                )}
                            </div>
                        </Card>
                    </div>

                    <Card title={`連携済みユーザー（${overview.total_links}件）`}>
                        <p style={{ marginTop: 0, fontSize: '0.85rem', opacity: 0.8 }}>
                            上の「ユーザー連携」からユーザーを選んで連携・更新・解除できます。管理画面の「Users」→
                            対象ユーザーの編集フォーム内「Discord ID」欄からも登録・変更・解除できます。
                        </p>
                        <Table<AdminLinkRow>
                            rows={overview.links}
                            columns={columns}
                            keyOf={(row) => row.discord_id}
                            emptyState='連携済みのユーザーはまだいません。'
                        />
                        {overview.total_links > overview.links.length && (
                            <p style={{ fontSize: '0.8rem', opacity: 0.7, marginBottom: 0 }}>
                                最新 {overview.links.length} 件を表示しています（全 {overview.total_links} 件）。
                            </p>
                        )}
                    </Card>
                </>
            )}
        </PageContentBlock>
    );
}
