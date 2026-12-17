export type ClaimStatusTotal = {
    status: string;
    count: number;
    amounts: { currency: string | null; amount: string }[];
};

const amountFormat = new Intl.NumberFormat(undefined, {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

export default function ClaimStatusTotals({
    totals,
}: {
    totals: ClaimStatusTotal[];
}) {
    return (
        <section className="space-y-2" aria-label="Totals by status">
            <h2 className="text-sm font-semibold">Totals by status</h2>
            {totals.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    No matching claims.
                </p>
            ) : (
                <dl className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,16rem),1fr))] gap-3">
                    {totals.map(({ status, count, amounts }) => (
                        <div
                            key={status}
                            className="grid grid-cols-[minmax(0,1fr)_auto] items-baseline gap-x-3 gap-y-1 rounded-xl border border-border/60 bg-card px-4 py-3"
                        >
                            <dt className="text-sm font-medium capitalize">
                                {status}
                            </dt>
                            <dd className="text-right text-sm whitespace-nowrap text-muted-foreground tabular-nums">
                                {count} {count === 1 ? 'claim' : 'claims'}
                            </dd>
                            {amounts.map(({ currency, amount }) => (
                                <dd
                                    key={currency ?? ''}
                                    className="col-span-full text-sm font-medium tabular-nums"
                                >
                                    {amountFormat.format(Number(amount))}
                                    <span className="ml-1.5 font-normal text-muted-foreground">
                                        {currency || '(currency not set)'}
                                    </span>
                                </dd>
                            ))}
                        </div>
                    ))}
                </dl>
            )}
        </section>
    );
}
