import { ReturnIndex } from '../../returns/_shared';

export default function PurchaseReturnIndex(props: {
    table: React.ComponentProps<typeof ReturnIndex>['table'];
}) {
    return (
        <ReturnIndex
            {...props}
            title="Retur Pembelian"
            partyLabel="Pemasok"
            balanceLabel="Piutang ke pemasok"
        />
    );
}
