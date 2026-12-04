/**
 * Deploy NEW-token RaceWalletRaceStake + RaceRewardVault.
 * Does NOT touch old WRS 0xbcb767… / old vault 0xa595… (legacy 0xa296 RACE).
 *
 *   npx hardhat run scripts/deploy-wallet-race-stake-new-token.js --network bsc
 *
 * Env: RACE_TOKEN_CONTRACT (0xd1ae…), RACE_INTERNAL_SWAP (price), USDT, PANCAKE_ROUTER,
 *      RACE_MULTISIG_CONTRACT, RACE_TREASURY_CONTRACT, optional RACE_ICO_CONTRACT
 */
const hre = require('hardhat');
const fs = require('fs');
const path = require('path');

async function main() {
    const { ethers, network } = hre;
    const [deployer] = await ethers.getSigners();

    const multisig = (process.env.RACE_MULTISIG_CONTRACT || '').trim();
    const usdt = (process.env.USDT_CONTRACT_BEP20 || process.env.USDT_CONTRACT || '').trim();
    const race = (process.env.RACE_TOKEN_CONTRACT || '').trim();
    const router = (process.env.PANCAKE_ROUTER || '0x10ED43C718714eb63d5aA57B78B54704E256024E').trim();
    const treasury = (process.env.RACE_TREASURY_CONTRACT || '').trim();
    const ico = (process.env.RACE_ICO_CONTRACT || '').trim();
    // Prefer live InternalSwap with new RACE liquidity (0x67fD…); do not use stale 0x56Abe… without price.
    const priceFeed = (
        process.env.RACE_WALLET_STAKE_PRICE_FEED ||
        process.env.RACE_INTERNAL_SWAP ||
        '0x67fDfEb529999369562cbFCb0836f69a12f715E1'
    ).trim();
    const legacyWrs = '0xbcb76726D87e0c794Ae34BBf692c2D204eF9B29c';
    const legacyVault = '0xa59543817202fE2967be2B6e9EE081b765aE8958';

    if (![multisig, usdt, race, router, treasury, priceFeed].every((a) => /^0x[a-fA-F0-9]{40}$/i.test(a))) {
        throw new Error(
            'Need RACE_MULTISIG_CONTRACT, USDT_CONTRACT_BEP20, RACE_TOKEN_CONTRACT, PANCAKE_ROUTER, RACE_TREASURY_CONTRACT, RACE_INTERNAL_SWAP',
        );
    }
    if (race.toLowerCase() === '0xa29683442d9221df0eb7aff3932c1e165ffa93eb') {
        throw new Error('Refusing: RACE_TOKEN_CONTRACT looks like LEGACY token. Use new 0xd1ae…');
    }

    console.log('network', network.name, network.config.chainId);
    console.log('deployer', deployer.address);
    console.log('NEW race', race);
    console.log('priceFeed (InternalSwap)', priceFeed);
    console.log('legacy WRS left alone', legacyWrs);
    console.log('legacy vault left alone', legacyVault);

    const Vault = await ethers.getContractFactory('RaceRewardVault');
    const vault = await Vault.deploy(deployer.address, race);
    await vault.waitForDeployment();
    const vaultAddr = await vault.getAddress();
    console.log('NEW RaceRewardVault', vaultAddr);

    const Stake = await ethers.getContractFactory('RaceWalletRaceStake');
    const stake = await Stake.deploy(deployer.address, usdt, race, router, vaultAddr);
    await stake.waitForDeployment();
    const stakeAddr = await stake.getAddress();
    console.log('NEW RaceWalletRaceStake', stakeAddr);

    let tx = await stake.setPriceFeed(priceFeed);
    await tx.wait();
    console.log('setPriceFeed OK');

    tx = await stake.setTransferTaxBps(0);
    await tx.wait();
    console.log('setTransferTaxBps(0) OK');

    tx = await stake.setMaturityTreasury(treasury);
    await tx.wait();
    console.log('setMaturityTreasury OK');

    if (/^0x[a-fA-F0-9]{40}$/i.test(ico)) {
        tx = await stake.setIcoContract(ico);
        await tx.wait();
        console.log('setIcoContract OK');
    }

    tx = await vault.setPayer(stakeAddr, true);
    await tx.wait();
    console.log('vault.setPayer(stake) OK');

    // Stake create works now; claims/compound need vault funded with RACE (or Multisig enable later).
    tx = await stake.setClaimEnabled(false);
    await tx.wait();
    console.log('claimEnabled=false (fund vault + Multisig enable later)');

    const livePrice = await stake.livePancakeRacePriceUsdt();
    console.log('live price USDT/RACE', ethers.formatEther(livePrice));
    if (livePrice === 0n) {
        throw new Error('Price feed returned 0 — abort before ownership transfer');
    }

    tx = await stake.transferOwnership(multisig);
    await tx.wait();
    console.log('stake ownership → Multisig');

    tx = await vault.transferOwnership(multisig);
    await tx.wait();
    console.log('vault ownership → Multisig');

    const outDir = path.join(__dirname, '..', 'deployments', network.name === 'bsc' ? 'mainnet' : network.name);
    fs.mkdirSync(outDir, { recursive: true });
    const payload = {
        network: network.name,
        chainId: network.config.chainId,
        note: 'NEW RACE (0xd1ae) wallet stake — old WRS/vault untouched',
        deployedAt: new Date().toISOString(),
        deployer: deployer.address,
        owner: multisig,
        RaceWalletRaceStake: stakeAddr,
        RaceRewardVault: vaultAddr,
        raceToken: race,
        usdt,
        pancakeRouter: router,
        priceFeed,
        maturityTreasury: treasury,
        icoContract: ico || null,
        claimEnabled: false,
        legacyUntouched: { RaceWalletRaceStake: legacyWrs, RaceRewardVault: legacyVault },
        env: {
            RACE_WALLET_STAKE_CONTRACT: stakeAddr,
            RACE_WALLET_STAKE_TOKEN: race,
            RACE_WALLET_STAKE_REWARD_VAULT: vaultAddr,
            RACE_WALLET_STAKE_LEGACY_CONTRACT: legacyWrs,
        },
    };
    const outFile = path.join(outDir, 'RaceWalletRaceStake.new-token.json');
    fs.writeFileSync(outFile, JSON.stringify(payload, null, 2));
    fs.writeFileSync(path.join(outDir, 'RaceWalletRaceStake.new-token-latest.json'), JSON.stringify(payload, null, 2));
    console.log('wrote', outFile);

    console.log('\n=== SET THESE ===');
    console.log(`RACE_WALLET_STAKE_CONTRACT=${stakeAddr}`);
    console.log(`RACE_WALLET_STAKE_TOKEN=${race}`);
    console.log(`RACE_WALLET_STAKE_REWARD_VAULT=${vaultAddr}`);
    console.log('\nNext: Multisig fund vault with RACE, then setClaimEnabled(true)');
}

main().catch((e) => {
    console.error(e);
    process.exit(1);
});
