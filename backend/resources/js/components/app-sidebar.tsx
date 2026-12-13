import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Box, Clapperboard, ClipboardCheck, GraduationCap, LayoutGrid, Mic } from 'lucide-react';
import AppLogo from './app-logo';

export function AppSidebar() {
    const { can } = usePage<SharedData>().props;
    const items: NavItem[] = [{ title: 'Dashboard', url: '/dashboard', icon: LayoutGrid }];
    if (can?.manage) items.push({ title: 'Exams & content', url: '/hq/exams', icon: GraduationCap });
    if (can?.review) items.push({ title: 'Review queue', url: '/review', icon: ClipboardCheck });
    if (can?.review) items.push({ title: 'Lessons', url: '/lessons', icon: Clapperboard });
    if (can?.review) items.push({ title: '3D models', url: '/models', icon: Box });
    if (can?.manage) items.push({ title: 'Voice and presenter', url: '/hq/media', icon: Mic });

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/dashboard" prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={items} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
