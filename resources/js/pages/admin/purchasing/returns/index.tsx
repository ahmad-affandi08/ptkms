import { ReturnIndex } from '../../returns/_shared';

export default function PurchaseReturnIndex(
    props: Pick<
        React.ComponentProps<typeof ReturnIndex>,
        'table' | 'filterOptions'
    >,
) {
    return (
        <ReturnIndex
            {...props}
            title="Retur Pembelian"
            partyLabel="Pemasok"
            balanceLabel="Piutang ke pemasok"
        />
    );
}
