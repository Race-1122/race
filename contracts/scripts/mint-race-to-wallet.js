/**
 * Settle RACE to user wallet via RaceIncomeModule.settleTo (poster).
 * Env:
 *   BSC_RPC_URL
 *   RACE_INCOME_MODULE (preferred) or falls back error
 *   RACE_INCOME_MINTER_PRIVATE_KEY  (must be Multisig-approved poster)
 *   MINT_TO
 *   MINT_AMOUNT_WEI
 *   MINT_KIND (optional, default 6 = team/other)
 *   MINT_EVENT_ID (optional bytes32 hex; auto-generated if empty)
 */
const { ethers } = require('ethers');
const crypto = require('crypto');

async function main() {
  const rpc = process.env.BSC_RPC_URL || process.env.RPC_URL;
  const pk = process.env.RACE_INCOME_MINTER_PRIVATE_KEY || process.env.PRIVATE_KEY;
  const moduleAddr = process.env.RACE_INCOME_MODULE || process.env.RACE_INCOME_MODULE_CONTRACT;
  const to = process.env.MINT_TO;
  const amountWei = process.env.MINT_AMOUNT_WEI;
  const kind = Number(process.env.MINT_KIND || '6');

  if (!rpc || !pk || !moduleAddr || !to || !amountWei) {
    throw new Error(
      'Need BSC_RPC_URL, RACE_INCOME_MINTER_PRIVATE_KEY, RACE_INCOME_MODULE, MINT_TO, MINT_AMOUNT_WEI',
    );
  }

  const provider = new ethers.JsonRpcProvider(rpc);
  const wallet = new ethers.Wallet(pk.startsWith('0x') ? pk : `0x${pk}`, provider);
  const abi = [
    'function settleTo(address user,uint8 kind,uint256 amount,bytes32 eventId)',
    'function isPoster(address) view returns (bool)',
    'function isWired() view returns (bool)',
  ];
  const module = new ethers.Contract(moduleAddr, abi, wallet);

  if (!(await module.isPoster(wallet.address))) {
    throw new Error(
      `Wallet ${wallet.address} is not IncomeModule poster — Multisig must setPoster first`,
    );
  }
  if (!(await module.isWired())) {
    throw new Error('IncomeModule is not wired (RaceCoin.setIncomeModule pending Multisig)');
  }

  let eventId = (process.env.MINT_EVENT_ID || '').trim();
  if (!eventId || eventId === '0x' || eventId.length !== 66) {
    eventId = '0x' + crypto.randomBytes(32).toString('hex');
  }

  const tx = await module.settleTo(to, kind, amountWei, eventId);
  const receipt = await tx.wait();
  process.stdout.write(
    JSON.stringify({
      ok: true,
      txHash: receipt.hash,
      to,
      amountWei: amountWei.toString(),
      minter: wallet.address,
      module: moduleAddr,
      eventId,
      kind,
    }) + '\n',
  );
}

main().catch((e) => {
  process.stderr.write(String(e && e.message ? e.message : e) + '\n');
  process.exit(1);
});
