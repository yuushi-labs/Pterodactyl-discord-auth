import type { ChangeEvent } from 'react';
import { Input, Label, type FormExtension } from '@pterodactyl/sdk';

export type DiscordIdValues = {
    discord_id?: string | null;
};

/**
 * The "Discord ID" field shown under the administrator's user create/edit form
 * (`forms.extend('admin.user', …)`). The value is validated and saved by
 * `YuushiLabs\DiscordAuth\Fields\DiscordUserIdFields`.
 */
const DiscordUserIdField: FormExtension<DiscordIdValues, 'admin.user'> = ({ field, mode }) => {
    const discord = field('discord_id');
    const value = typeof discord.value === 'string' || typeof discord.value === 'number' ? String(discord.value) : '';

    return (
        <div>
            <Label htmlFor={discord.id}>Discord ID</Label>
            <Input
                id={discord.id}
                name={discord.name}
                type='text'
                inputMode='numeric'
                autoComplete='off'
                spellCheck={false}
                placeholder='例: 123456789012345678'
                value={value}
                $hasError={discord.error !== undefined}
                onChange={(event: ChangeEvent<HTMLInputElement>) => {
                    const next = event.target.value.trim();
                    discord.setValue(next === '' ? null : next);
                }}
            />
            {discord.error ? (
                <p style={{ margin: '0.35rem 0 0', fontSize: '0.8rem', color: 'var(--destructive, #ef4444)' }}>{discord.error}</p>
            ) : (
                <p style={{ margin: '0.35rem 0 0', fontSize: '0.8rem', opacity: 0.75 }}>
                    17〜20桁の Discord ユーザー ID（Snowflake）。登録すると、その Discord アカウントでもパネルにログインできるようになります。
                    {mode === 'edit' ? ' 空欄にすると連携を解除します。' : ' 空欄のままでも後から登録できます。'}
                </p>
            )}
        </div>
    );
};

export default DiscordUserIdField;
