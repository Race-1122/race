require('@nomicfoundation/hardhat-toolbox');
const path = require('path');
const fs = require('fs');
const { loadContractsEnv, parseEnvFile, looksLikePlaceholderKey } = require('./scripts/lib/loadContractsEnv');
loadContractsEnv();

/** Testnet network must NEVER fall back to production DEPLOYER_PRIVATE_KEY. */
function bscTestnetAccounts() {
    const testnetPath = path.join(__dirname, '.env.testnet');
    if (!fs.existsSync(testnetPath)) {
        return [];
    }
    const t = parseEnvFile(testnetPath);
    const pk = (t.TESTNET_DEPLOYER_PRIVATE_KEY || '').trim();
    if (!pk || looksLikePlaceholderKey(pk)) {
        return [];
    }
    return [pk.startsWith('0x') ? pk : `0x${pk}`];
}

function bscTestnetRpc() {
    const testnetPath = path.join(__dirname, '.env.testnet');
    if (fs.existsSync(testnetPath)) {
        const t = parseEnvFile(testnetPath);
        if (t.BSC_TESTNET_RPC) return t.BSC_TESTNET_RPC;
        if (t.BSC_TESTNET_RPC_URL) return t.BSC_TESTNET_RPC_URL;
    }
    return process.env.BSC_TESTNET_RPC || 'https://bsc-testnet.bnbchain.org';
}

/** @type import('hardhat/config').HardhatUserConfig */
module.exports = {
    paths: {
        sources: './src',
        tests: './test',
        cache: './cache',
        artifacts: './artifacts',
    },
    solidity: {
        version: '0.8.22',
        settings: {
            optimizer: { enabled: true, runs: 200 },
            viaIR: true,
        },
        // RaceCoin is near EIP-170; size-first compile for that file only.
        overrides: {
            'src/RaceCoin.sol': {
                version: '0.8.22',
                settings: {
                    optimizer: { enabled: true, runs: 1 },
                    viaIR: true,
                    metadata: { bytecodeHash: 'none' },
                },
            },
        },
    },
    networks: {
        hardhat: {
            chainId: 31337,
            // RaceCoin is near EIP-170; allow local tests while size is optimized for deploy.
            allowUnlimitedContractSize: true,
        },
        bscTestnet: {
            url: bscTestnetRpc(),
            chainId: 97,
            timeout: 120_000,
            accounts: bscTestnetAccounts(),
            // BSC Testnet rejects very low tips; pin a safe legacy gasPrice (3 gwei).
            gasPrice: 3_000_000_000,
        },
        bsc: {
            url: (() => {
                const mainnetPath = path.join(__dirname, '.env.mainnet');
                if (fs.existsSync(mainnetPath)) {
                    const t = parseEnvFile(mainnetPath);
                    if (t.BSC_MAINNET_RPC) return t.BSC_MAINNET_RPC;
                }
                return process.env.BSC_MAINNET_RPC || 'https://bsc-dataseed.binance.org';
            })(),
            chainId: 56,
            timeout: 180_000,
            // Prefer dedicated MAINNET_DEPLOYER_PRIVATE_KEY from .env.mainnet; never use testnet keys.
            accounts: (() => {
                const mainnetPath = path.join(__dirname, '.env.mainnet');
                if (fs.existsSync(mainnetPath)) {
                    const t = parseEnvFile(mainnetPath);
                    const pk = (t.MAINNET_DEPLOYER_PRIVATE_KEY || '').trim();
                    if (pk && !looksLikePlaceholderKey(pk)) {
                        return [pk.startsWith('0x') ? pk : `0x${pk}`];
                    }
                }
                return process.env.DEPLOYER_PRIVATE_KEY ? [process.env.DEPLOYER_PRIVATE_KEY] : [];
            })(),
        },
    },
    etherscan: {
        apiKey: {
            bsc: process.env.BSCSCAN_API_KEY || process.env.ETHERSCAN_API_KEY || '',
        },
        // BscScan moved to Etherscan API v2 (old api.bscscan.com/api 308s).
        customChains: [
            {
                network: 'bsc',
                chainId: 56,
                urls: {
                    apiURL: 'https://api.etherscan.io/v2/api?chainid=56',
                    browserURL: 'https://bscscan.com',
                },
            },
        ],
        enabled: Boolean(process.env.BSCSCAN_API_KEY || process.env.ETHERSCAN_API_KEY),
    },
    sourcify: {
        enabled: true,
        apiUrl: 'https://sourcify.dev/server',
        browserUrl: 'https://repo.sourcify.dev',
    },
};
