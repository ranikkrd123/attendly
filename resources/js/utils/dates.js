/** Today in the company's time zone as YYYY-MM-DD. toISOString() gives the UTC date, which is a day behind until 05:30 IST. */
export function todayString() {
    return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date());
}
