import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';

export type NavGroup = { label: string; items: NavItem[] };

const KEY = 'mva.nav.open';
const matches = (url: string, item: NavItem) => url === item.url || (item.url !== '/dashboard' && url.startsWith(item.url));

function saved(): Record<string, boolean> {
    try {
        return JSON.parse(window.localStorage.getItem(KEY) ?? '{}');
    } catch {
        return {};
    }
}

/**
 * Sprint 28A: the sidebar in a few named groups instead of one long list. The first group is always open;
 * the others fold, and the group holding the current page opens by itself. Choices are remembered per browser.
 */
export function NavMain({ items = [], groups }: { items?: NavItem[]; groups?: NavGroup[] }) {
    const page = usePage();
    const all: NavGroup[] = groups ?? [{ label: 'Platform', items }];
    // Only the closest match is highlighted, so "My work" (/studio/my-work) does not also light up "Content Studio" (/studio).
    const best = all
        .flatMap((g) => g.items)
        .filter((item) => matches(page.url, item))
        .sort((a, b) => b.url.length - a.url.length)[0]?.url;
    const isActive = (_url: string, item: NavItem) => item.url === best;
    const [open, setOpen] = useState<Record<string, boolean>>(() => (typeof window === 'undefined' ? {} : saved()));
    const toggle = (label: string, value: boolean) => {
        const next = { ...open, [label]: value };
        setOpen(next);
        try {
            window.localStorage.setItem(KEY, JSON.stringify(next));
        } catch {
            // private mode: the choice just isn't remembered
        }
    };

    return (
        <>
            {all
                .filter((g) => g.items.length > 0)
                .map((g, i) => {
                    const menu = (
                        <SidebarMenu>
                            {g.items.map((item) => (
                                <SidebarMenuItem key={item.title}>
                                    <SidebarMenuButton asChild isActive={isActive(page.url, item)} tooltip={item.title}>
                                        <Link href={item.url} prefetch>
                                            {item.icon && <item.icon />}
                                            <span>{item.title}</span>
                                        </Link>
                                    </SidebarMenuButton>
                                </SidebarMenuItem>
                            ))}
                        </SidebarMenu>
                    );
                    if (i === 0 || all.length === 1) {
                        return (
                            <SidebarGroup key={g.label} className="px-2 py-0">
                                <SidebarGroupLabel>{g.label}</SidebarGroupLabel>
                                {menu}
                            </SidebarGroup>
                        );
                    }
                    const here = g.items.some((item) => isActive(page.url, item));
                    return (
                        <Collapsible key={g.label} open={open[g.label] ?? here} onOpenChange={(v) => toggle(g.label, v)} asChild>
                            <SidebarGroup className="px-2 py-0">
                                <SidebarGroupLabel asChild>
                                    <CollapsibleTrigger className="group/label flex w-full items-center">
                                        <span className="flex-1 text-left">{g.label}</span>
                                        <ChevronRight
                                            className="size-3.5 transition-transform group-data-[state=open]/label:rotate-90"
                                            aria-hidden="true"
                                        />
                                    </CollapsibleTrigger>
                                </SidebarGroupLabel>
                                <CollapsibleContent>{menu}</CollapsibleContent>
                            </SidebarGroup>
                        </Collapsible>
                    );
                })}
        </>
    );
}
