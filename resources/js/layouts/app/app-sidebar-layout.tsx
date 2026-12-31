import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    return (
        <AppShell variant="sidebar">
            <AppSidebar />
            <AppContent variant="sidebar" className="overflow-x-hidden">
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                <div className="flex flex-1 flex-col">{children}</div>
                <footer className="mt-auto border-t border-border/60 bg-card/40 px-6 py-3 text-xs text-muted-foreground">
                    <div className="mx-auto flex w-full max-w-full flex-wrap items-center justify-between gap-2 2xl:max-w-[1600px]">
                        <span>
                            &copy; {new Date().getFullYear()} Pwoli. All rights
                            reserved.
                        </span>
                        <span>HRMS &amp; CRM Portal</span>
                    </div>
                </footer>
            </AppContent>
        </AppShell>
    );
}
