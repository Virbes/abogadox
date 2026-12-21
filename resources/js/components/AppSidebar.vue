<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { FileSpreadsheet, FileText, Files, UserCog, Users } from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { index as clientsIndex } from '@/routes/clients';
import {
    bulk as contractsBulk,
    index as contractsIndex,
} from '@/routes/contracts';
import { index as templatesIndex } from '@/routes/templates';
import { index as usersIndex } from '@/routes/users';
import type { NavItem } from '@/types';

const page = usePage();

const mainNavItems = computed<NavItem[]>(() => {
    const items: NavItem[] = [
        {
            title: 'Clientes',
            href: clientsIndex(),
            icon: Users,
        },
        {
            title: 'Contratos',
            href: contractsIndex(),
            icon: FileText,
        },
        {
            title: 'Excel',
            href: contractsBulk(),
            icon: FileSpreadsheet,
        },
        {
            title: 'Plantillas',
            href: templatesIndex(),
            icon: Files,
        },
    ];

    if (page.props.auth.user?.is_admin) {
        items.push({
            title: 'Usuarios',
            href: usersIndex(),
            icon: UserCog,
        });
    }

    return items;
});

const footerNavItems: NavItem[] = [];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="clientsIndex()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
