import { useCallback, useEffect, useMemo, useState } from 'react';
import {
    Alert,
    Badge,
    Button,
    Card,
    CopyOnClick,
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
    type TableColumn,
} from '@pterodactyl/sdk';
import {
    deleteAdminLink,
    fetchAdminOverview,
    saveAdminSettings,
    type AdminLinkRow,
    type AdminOverview,
    type AdminSettings,
} from '../api';
import { formatDateTime, formatDiscordId, formatGuildIds, parseGuildIds } from '../format.js';

interface FormState {
    enabled: boolean;
    loginTrigger: 'button' | 'auto';
    allowRegistration: boolean;
    requireVerifiedEmail: boolean;
    allowLinkFlow: boolean;
    guildIdsText: string;
}

function toFormState(settings: AdminSettings): FormState {
    return {
        enabled: settings.enabled,
        loginTrigger: settings.login_trigger === 'auto' ? 'auto' : 'button',
        allowRegistration: settings.allow_registration,
        requireVerifiedEmail: settings.require_verified_email,
        allowLinkFlow: settings.allow_link_flow,
        guildIdsText: formatGuildIds(settings.allowed_guild_ids),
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
 * /panel/settings/discord — root-admin settings page for the Discord Auth extension.
 */
export default function AdminDiscordScreen(_props: ScreenComponentProps) {
    const [overview, setOverview] = useState<AdminOverview | null>(null);
    const [form, setForm] = useState<FormState | null>(null);
    const [loadError, setLoadError] = useState<string | null>(null);
    const [formError, setFormError] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);
    const [deletingId, setDeletingId] = useState<string | null>(null);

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

    const onDeleteLink = async (row: AdminLinkRow) => {
        const userLabel = row.user ? `${row.user.username}（${row.user.email}）` : '不明なユーザー';
        const discordLabel = row.discord_username ? `${row.discord_username}（${row.discord_id}）` : row.discord_id;

        if (!window.confirm(`${userLabel} と Discord アカウント ${discordLabel} の連携を解除しますか？`)) {
            return;
        }

        setDeletingId(row.discord_id);
        try {
            await deleteAdminLink(row.discord_id);
            toast.success('Discord 連携を解除しました');
            await load();
        } catch (cause) {
            toast.error(httpErrorToHuman(cause));
        } finally {
            setDeletingId(null);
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
                    <Button
                        color='red'
                        isSecondary
                        size='small'
                        isLoading={deletingId === row.discord_id}
                        onClick={() => void onDeleteLink(row)}
                    >
                        連携解除
                    </Button>
                ),
            },
        ],
        [deletingId],
    );

    return (
        <PageContentBlock title='Discord 認証'>
            <PageHeading
                title='Discord 認証'
                description='Discord OAuth2 ログインの設定、リダイレクト URL の確認、連携済みユーザーの管理を行います。シークレットは .env にのみ保存され、この画面には表示されません。'
            />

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

                    <Card title={`連携済みユーザー（${overview.total_links}件）`}>
                        <p style={{ marginTop: 0, fontSize: '0.85rem', opacity: 0.8 }}>
                            ユーザー個別の Discord ID は、管理画面の「Users」→ 対象ユーザーの編集フォーム内「Discord ID」欄からも登録・変更・解除できます。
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
