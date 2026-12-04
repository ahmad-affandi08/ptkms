import { Link } from '@inertiajs/react';
import { ScrollArea, Tooltip } from '@mantine/core';
import { Icon } from '../components/icon';
import type { NavGroup } from '../lib/types';

/** Navigasi berkelompok; `collapsed` menyisakan ikon saja (dengan tooltip). */
export function Sidebar({
    nav,
    collapsed,
    onNavigate,
}: {
    nav: NavGroup[];
    collapsed: boolean;
    onNavigate: () => void;
}) {
    return (
        <ScrollArea className="min-h-0 flex-1" type="auto" scrollbarSize={6}>
            <nav aria-label="Menu utama" className="px-2.5 pt-1 pb-6">
                {nav.map((g) => (
                    <div key={g.group} className="mt-4 first:mt-1">
                        {collapsed ? (
                            <div className="mx-2 mb-1.5 h-px bg-(--color-line)" />
                        ) : (
                            <div className="mb-1 px-2.5 font-display text-[0.6875rem] font-semibold tracking-[0.09em] text-(--color-steel) uppercase">
                                {g.group}
                            </div>
                        )}
                        <ul className="m-0 grid list-none gap-px p-0">
                            {g.items.map((it) => {
                                const link = (
                                    <Link
                                        href={it.url}
                                        onClick={onNavigate}
                                        aria-current={
                                            it.active ? 'page' : undefined
                                        }
                                        className={[
                                            'relative flex items-center gap-2.5 rounded-[3px] py-[7px] text-[0.8125rem] leading-tight font-medium no-underline',
                                            collapsed
                                                ? 'justify-center px-0'
                                                : 'px-2.5',
                                            it.active
                                                ? 'bg-white font-semibold text-(--color-signal-dark) shadow-[0_0_0_1px_var(--color-line)] before:absolute before:inset-y-1.5 before:left-0 before:w-[3px] before:rounded-r before:bg-(--color-signal)'
                                                : 'text-stone-700 hover:bg-black/[0.045] hover:text-(--color-ink)',
                                        ].join(' ')}
                                    >
                                        <span className="shrink-0">
                                            <Icon name={it.icon} size={17} />
                                        </span>
                                        {!collapsed && (
                                            <span className="min-w-0 flex-1 truncate">
                                                {it.label}
                                            </span>
                                        )}
                                        {it.badge !== null &&
                                            it.badge !== undefined &&
                                            it.badge !== 0 &&
                                            it.badge !== '' && (
                                                <span
                                                    className={
                                                        collapsed
                                                            ? 'absolute top-0.5 right-1.5 size-2 rounded-full bg-(--color-signal)'
                                                            : 'tnum rounded-full bg-(--color-signal) px-1.5 text-[0.6875rem] leading-[1.35] font-semibold text-white'
                                                    }
                                                >
                                                    {collapsed ? '' : it.badge}
                                                </span>
                                            )}
                                    </Link>
                                );

                                return (
                                    <li key={it.url + it.label}>
                                        {collapsed ? (
                                            <Tooltip
                                                label={it.label}
                                                position="right"
                                                withArrow
                                            >
                                                {link}
                                            </Tooltip>
                                        ) : (
                                            link
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    </div>
                ))}
            </nav>
        </ScrollArea>
    );
}
