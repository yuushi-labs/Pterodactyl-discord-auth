import { useCallback, useEffect, useState } from 'react';
import {
    Alert,
    Badge,
    Button,
    Card,
    LinkButton,
    PageContentBlock,
    PageHeading,
    toast,
    httpErrorToHuman,
    type ScreenComponentProps,
} from '@pterodactyl/sdk';
import { fetchAccountStatus, unlinkMyDiscord, type AccountStatus } from '../api';
import { formatDateTime } from '../format.js';

/**
 * /account/discord — the signed-in user's own Discord link status and controls.
 */
export default function AccountDiscordScreen(_props: ScreenComponentProps) {
    const [status, setStatus] = useState<AccountStatus | null>(null);
    const [loadError, setLoadError] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    const load = useCallback(async () => {
        try {
            setStatus(await fetchAccountStatus());
            setLoadError(null);
        } catch (cause) {
            setLoadError(httpErrorToHuman(cause));
        }
    }, []);

    useEffect(() => {
        void load();
    }, [load]);

    useEffect(() => {
        const params = new URLSearchParams(window.location.search);
        if (params.get('linked') === '1') setNotice('Discord アカウントを連携しました。');
        else if (params.get('unlinked') === '1') setNotice('Discord アカウントの連携を解除しました。');
    }, []);

    const onUnlink = async () => {
        if (!window.confirm('Discord アカウントの連携を解除しますか？ 解除すると、この Discord アカウントではログインできなくなります。')) {
            return;
        }

        setBusy(true);
        try {
            await unlinkMyDiscord();
            toast.success('Discord 連携を解除しました');
            setNotice('Discord アカウントの連携を解除しました。');
            await load();
        } catch (cause) {
            toast.error(httpErrorToHuman(cause));
        } finally {
            setBusy(false);
        }
    };

    const canLink = status !== null && status.enabled && status.configured;

    return (
        <PageContentBlock title='Discord 連携'>
            <PageHeading
                title='Discord 連携'
                description='Discord アカウントを Pterodactyl アカウントに連携すると、ログイン画面の「Discord でログイン」からサインインできます。'
            />

            {notice && (
                <div style={{ marginBottom: '1rem' }}>
                    <Alert type='success'>{notice}</Alert>
                </div>
            )}

            {loadError && (
                <div style={{ marginBottom: '1rem' }}>
                    <Alert type='danger' title='連携状態を読み込めませんでした'>
                        {loadError}
                    </Alert>
                </div>
            )}

            <Card title='連携状態' loading={status === null && loadError === null}>
                {status && (
                    <div>
                        {status.linked ? (
                            <div>
                                <div style={{ display: 'flex', alignItems: 'center', gap: '0.75rem', marginBottom: '1rem' }}>
                                    {status.discord_avatar && (
                                        <img
                                            src={status.discord_avatar}
                                            alt=''
                                            width={48}
                                            height={48}
                                            style={{ borderRadius: '50%', width: 48, height: 48, objectFit: 'cover' }}
                                        />
                                    )}
                                    <div>
                                        <div style={{ fontWeight: 700, display: 'flex', alignItems: 'center', gap: '0.5rem' }}>
                                            {status.discord_username ? `@${status.discord_username}` : 'Discord アカウント'}
                                            <Badge tone='success' variant='soft'>
                                                連携済み
                                            </Badge>
                                        </div>
                                        <div style={{ fontSize: '0.8rem', opacity: 0.75, fontFamily: 'ui-monospace, monospace' }}>
                                            Discord ID: {status.discord_id}
                                        </div>
                                        <div style={{ fontSize: '0.8rem', opacity: 0.75 }}>連携日時: {formatDateTime(status.linked_at)}</div>
                                    </div>
                                </div>
                                <p style={{ fontSize: '0.9rem', opacity: 0.8, marginTop: 0 }}>
                                    この Discord アカウントで、ログイン画面からサインインできます。解除すると、次回からこの Discord アカウントではログインできなくなります。
                                </p>
                                <div style={{ display: 'flex', gap: '0.75rem', flexWrap: 'wrap', marginTop: '1rem' }}>
                                    {canLink && (
                                        <LinkButton href='/discord-auth/login?mode=link' color='grey' isSecondary size='small'>
                                            別の Discord アカウントに変更する
                                        </LinkButton>
                                    )}
                                    <Button color='red' isSecondary size='small' isLoading={busy} onClick={() => void onUnlink()}>
                                        連携解除
                                    </Button>
                                </div>
                            </div>
                        ) : (
                            <div>
                                <p style={{ marginTop: 0, display: 'flex', alignItems: 'center', gap: '0.5rem' }}>
                                    <Badge tone='neutral' variant='soft'>
                                        未連携
                                    </Badge>
                                    Discord アカウントはまだ連携されていません。
                                </p>

                                {status.enabled && status.configured ? (
                                    <div>
                                        <p style={{ fontSize: '0.9rem', opacity: 0.8 }}>
                                            「Discord と連携する」を押すと Discord の認証画面に移動します。認証後にこの Pterodactyl アカウントへ自動で紐づきます。
                                        </p>
                                        <LinkButton href='/discord-auth/login?mode=link' color='primary' size='large'>
                                            Discord と連携する
                                        </LinkButton>
                                    </div>
                                ) : (
                                    <Alert type='warning' title='現在は連携できません'>
                                        {!status.configured
                                            ? '管理者が Discord OAuth2 の設定（.env の DISCORD_CLIENT_ID / DISCORD_CLIENT_SECRET）を完了していません。'
                                            : '管理者が Discord 認証を無効にしています。'}
                                    </Alert>
                                )}
                            </div>
                        )}

                        <p style={{ fontSize: '0.8rem', opacity: 0.7, marginBottom: 0, marginTop: '1.25rem' }}>
                            管理者があなたのユーザー設定に Discord ID を登録した場合も、その Discord アカウントでログインできます。
                        </p>
                    </div>
                )}
            </Card>
        </PageContentBlock>
    );
}
