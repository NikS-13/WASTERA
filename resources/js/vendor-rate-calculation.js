export const calculateVendorRateCents = (netWeightMilliKg, rateCentsPerTon) => {
    if (!Number.isSafeInteger(netWeightMilliKg)
        || netWeightMilliKg < 0
        || !Number.isSafeInteger(rateCentsPerTon)
        || rateCentsPerTon < 0
        || !Number.isSafeInteger(netWeightMilliKg * rateCentsPerTon)) {
        return null;
    }

    const calculatedCents = Math.round((netWeightMilliKg * rateCentsPerTon) / 1000000);

    return Number.isSafeInteger(calculatedCents) ? calculatedCents : null;
};
