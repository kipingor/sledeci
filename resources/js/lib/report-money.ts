/** An amount on a client report. Reports made before the currency was recorded show the number alone. */
export const reportMoney = (amount: number, currency?: string | null) =>
    `${currency ? `${currency} ` : ''}${Number(amount ?? 0).toLocaleString('en-US', { maximumFractionDigits: 2 })}`;
