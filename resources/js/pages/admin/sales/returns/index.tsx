import { ReturnIndex } from '../../returns/_shared';

export default function SalesReturnIndex(props: {
    table: React.ComponentProps<typeof ReturnIndex>['table'];
}) {
    return (
        <ReturnIndex
            {...props}
            title="Retur Penjualan"
            partyLabel="Pelanggan"
            balanceLabel="Saldo kredit"
        />
    );
}
