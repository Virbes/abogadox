<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import ConfirmActionButton from '@/components/ConfirmActionButton.vue';
import DataTable from '@/components/DataTable.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { create, edit, index as usersIndex, status } from '@/routes/users';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Usuarios',
                href: usersIndex(),
            },
        ],
    },
});

const props = defineProps<{
    users: Array<{
        id: number;
        name: string;
        email: string;
        is_admin: boolean;
        is_active: boolean;
        last_login_at: string | null;
    }>;
}>();

const page = usePage();
const currentUserId = computed(() => page.props.auth.user.id);

function toggleStatus(user: (typeof props.users)[number]): void {
    router.patch(
        status.url(user.id),
        { is_active: !user.is_active },
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head title="Usuarios" />

    <div class="flex h-full flex-1 flex-col gap-6 px-4 py-6 md:px-6">
        <PageHeader
            title="Usuarios"
        >
            <template #actions>
                <Button as-child>
                    <Link :href="create()">Nuevo usuario</Link>
                </Button>
            </template>
        </PageHeader>

        <DataTable>
            <thead>
                <tr>
                    <th>Nombre</th>
                    <th class="hidden sm:table-cell">Correo</th>
                    <th class="hidden md:table-cell">Último ingreso</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="user in users" :key="user.id">
                    <td>
                        <div class="flex items-center gap-2">
                            <span class="font-medium">{{ user.name }}</span>
                            <Badge v-if="user.is_admin" variant="secondary">
                                Administrador
                            </Badge>
                        </div>
                    </td>
                    <td class="hidden sm:table-cell">{{ user.email }}</td>
                    <td class="hidden md:table-cell">
                        <span v-if="user.last_login_at">{{
                            user.last_login_at
                        }}</span>
                        <span v-else class="text-muted-foreground">Nunca</span>
                    </td>
                    <td>
                        <StatusBadge
                            :status="user.is_active ? 'active' : 'inactive'"
                        />
                    </td>
                    <td>
                        <div class="flex flex-wrap items-center gap-2">
                            <Button as-child size="sm" variant="outline">
                                <Link :href="edit(user.id)">Editar</Link>
                            </Button>
                            <ConfirmActionButton
                                v-if="
                                    !user.is_admin && user.id !== currentUserId
                                "
                                :label="
                                    user.is_active ? 'Desactivar' : 'Activar'
                                "
                                :title="
                                    user.is_active
                                        ? 'Desactivar usuario'
                                        : 'Activar usuario'
                                "
                                :description="
                                    user.is_active
                                        ? `¿Desactivar a ${user.name}? No podrá entrar al sistema.`
                                        : `¿Activar a ${user.name}? Podrá volver a entrar al sistema.`
                                "
                                :confirm-label="
                                    user.is_active ? 'Desactivar' : 'Activar'
                                "
                                :tone="
                                    user.is_active ? 'destructive' : 'default'
                                "
                                @confirm="toggleStatus(user)"
                            />
                        </div>
                    </td>
                </tr>
            </tbody>
        </DataTable>
    </div>
</template>
