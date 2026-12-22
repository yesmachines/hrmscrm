import { Form, Head } from '@inertiajs/react';
import { Lock, Mail } from 'lucide-react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    status?: string;
    canResetPassword: boolean;
};

export default function Login({ status, canResetPassword }: Props) {
    return (
        <>
            <Head title="Sign in" />

            <div className="mb-7 space-y-1.5 text-center">
                <h2 className="text-2xl font-bold tracking-tight text-neutral-900">
                    Welcome back!
                </h2>
                <p className="text-sm text-neutral-500">
                    Sign in to your PWOLI account
                </p>
            </div>

            {status && (
                <div className="mb-4 rounded-xl border border-[#8CC63F]/30 bg-[#8CC63F]/10 px-3 py-2 text-center text-sm font-medium text-[#4D7C0F]">
                    {status}
                </div>
            )}

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label
                                htmlFor="email"
                                className="text-sm font-medium text-neutral-700"
                            >
                                Email address
                            </Label>
                            <div className="relative">
                                <Mail className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-neutral-400" />
                                <Input
                                    id="email"
                                    type="email"
                                    name="email"
                                    required
                                    autoFocus
                                    tabIndex={1}
                                    autoComplete="email"
                                    placeholder="name@company.com"
                                    className="h-11 rounded-xl border-slate-200 bg-slate-50/50 pl-10 text-slate-900 placeholder:text-slate-400 focus-visible:border-[#8CC63F] focus-visible:bg-white focus-visible:ring-[#8CC63F]/25"
                                />
                            </div>
                            <InputError message={errors.email} />
                        </div>

                        <div className="grid gap-2">
                            <Label
                                htmlFor="password"
                                className="text-sm font-medium text-neutral-700"
                            >
                                Password
                            </Label>
                            <div className="relative">
                                <Lock className="pointer-events-none absolute top-1/2 left-3 z-10 size-4 -translate-y-1/2 text-neutral-400" />
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    required
                                    tabIndex={2}
                                    autoComplete="current-password"
                                    placeholder="Enter your password"
                                    className="h-11 rounded-xl border-slate-200 bg-slate-50/50 pr-10 pl-10 text-slate-900 placeholder:text-slate-400 focus-visible:border-[#8CC63F] focus-visible:bg-white focus-visible:ring-[#8CC63F]/25"
                                />
                            </div>
                            <InputError message={errors.password} />
                        </div>

                        <div className="flex items-center justify-between">
                            <label className="flex cursor-pointer items-center gap-2 text-sm text-neutral-600 select-none">
                                <input
                                    type="checkbox"
                                    name="remember"
                                    value="1"
                                    tabIndex={3}
                                    className="size-4 cursor-pointer rounded border-neutral-300 accent-[#8CC63F] focus:ring-[#8CC63F]/30"
                                />
                                <span>Remember me</span>
                            </label>

                            {canResetPassword && (
                                <TextLink
                                    href={request()}
                                    className="text-sm font-medium text-[#8CC63F] hover:text-[#7BB532]"
                                    tabIndex={5}
                                >
                                    Forgot Password?
                                </TextLink>
                            )}
                        </div>

                        <Button
                            type="submit"
                            className="mt-1 h-11 w-full rounded-lg bg-[#8CC63F] text-sm font-semibold text-white shadow-sm transition-colors hover:bg-[#7BB532] focus-visible:ring-[#8CC63F]/40"
                            tabIndex={4}
                            disabled={processing}
                            data-test="login-button"
                        >
                            <span className="inline-flex items-center gap-2">
                                {processing && <Spinner />}
                                Sign In
                            </span>
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

Login.layout = {
    title: '',
    description: '',
};
