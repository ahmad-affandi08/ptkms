import { ReturnIndex } from '../../returns/_shared';

export default function SalesReturnIndex(
    props: Pick<
        React.ComponentProps<typeof ReturnIndex>,
        'table' | 'filterOptions'
    >,
) {
    return (
        <ReturnIndex
            {...props}
            title="Retur Penjualan"
            partyLabel="Pelanggan"
            balanceLabel="Saldo kredit"
        />
    );
}
