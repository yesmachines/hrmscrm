import { usePage } from '@inertiajs/react';
import type { AuthLayoutProps } from '@/types';

export default function AuthBrandedLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    const { name } = usePage().props;
    const year = new Date().getFullYear();

    return (
        <div className="flex min-h-svh w-full flex-col bg-white text-neutral-900 lg:flex-row">
            {/* Left 50%: Full-Bleed Pwoli Hero Visual */}
            <div className="relative hidden w-full overflow-hidden bg-[#8CC63F] lg:block lg:w-1/2">
                <img
                    src="/images/pwoli-login-hero.jpg"
                    alt={`${name} — Work. Fun. Evolve.`}
                    className="size-full object-cover object-center"
                />
            </div>

            {/* Right 50%: Clean White Login Form Panel */}
            <div className="relative flex min-h-svh w-full flex-col justify-between bg-white px-6 py-10 sm:px-12 lg:w-1/2 lg:px-16">
                {/* Mobile-only top lime accent */}
                <div className="pointer-events-none absolute inset-x-0 top-0 h-1.5 bg-[#8CC63F] lg:hidden" />

                <div className="flex flex-1 flex-col items-center justify-center">
                    <div className="w-full max-w-[380px]">
                        {/* Centered Green Pwoli Logo */}
                        <div className="mb-6 flex justify-center">
                            <img
                                src="/pwoli-logo-green.png"
                                alt={name}
                                className="h-20 w-auto object-contain"
                            />
                        </div>

                        {(title || description) && (
                            <div className="mb-6 space-y-1.5 text-center">
                                {title && (
                                    <h2 className="text-2xl font-bold tracking-tight text-neutral-900">
                                        {title}
                                    </h2>
                                )}
                                {description && (
                                    <p className="text-sm text-neutral-500">
                                        {description}
                                    </p>
                                )}
                            </div>
                        )}

                        {children}
                    </div>
                </div>

                <footer className="pt-6 text-center text-xs text-neutral-400">
                    © {year} {name}. All rights reserved.
                </footer>
            </div>
        </div>
    );
}
