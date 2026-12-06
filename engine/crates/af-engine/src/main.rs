use std::{
    env,
    io::{self, Read, Write},
    process::ExitCode,
};

use afe_core::{ENGINE_VERSION, PRODUCT_ID, dispatch, operations};
use afe_protocol::{
    ErrorCode, MAX_REQUEST_BYTES, MAX_RESPONSE_BYTES, OperationCapabilities, PROTOCOL_LIMITS,
    PROTOCOL_VERSION, PROTOCOL_VERSIONS, ProtocolLimits, Response, decode_request,
};
use serde::Serialize;

#[derive(Serialize)]
struct Version {
    product: &'static str,
    engine_version: &'static str,
    protocol_version: u32,
    target: &'static str,
    source_revision: &'static str,
    protocol_versions: [u32; 1],
}

const VERSION: Version = Version {
    product: PRODUCT_ID,
    engine_version: ENGINE_VERSION,
    protocol_version: PROTOCOL_VERSION,
    target: env!("AFE_BUILD_TARGET"),
    source_revision: env!("AFE_BUILD_REVISION"),
    protocol_versions: PROTOCOL_VERSIONS,
};

#[derive(Serialize)]
struct Capabilities {
    engine_version: &'static str,
    protocol_versions: [u32; 1],
    modes: [&'static str; 1],
    operations: Vec<&'static OperationCapabilities>,
    limits: ProtocolLimits,
}

fn capabilities() -> Capabilities {
    Capabilities {
        engine_version: ENGINE_VERSION,
        protocol_versions: PROTOCOL_VERSIONS,
        modes: ["standalone_cli"],
        operations: operations().collect(),
        limits: PROTOCOL_LIMITS,
    }
}

#[derive(Serialize)]
struct Diagnostics {
    #[serde(flatten)]
    version: Version,
    dispatcher_available: bool,
    engine_ready: bool,
    installed_system_status: &'static str,
    capabilities: Capabilities,
}

fn main() -> ExitCode {
    let mut args = env::args_os().skip(1);
    let command = args.next();
    if args.next().is_some() {
        return usage();
    }

    let mut stdout = io::stdout().lock();
    let result = match command.as_deref().and_then(|arg| arg.to_str()) {
        None if command.is_none() => write_identity(&mut stdout),
        Some("--version") => write_identity(&mut stdout),
        Some("version") => write_json(&mut stdout, &VERSION),
        Some("diagnostics") => {
            let capabilities = capabilities();
            let dispatcher_available = !capabilities.operations.is_empty();
            write_json(
                &mut stdout,
                &Diagnostics {
                    version: VERSION,
                    dispatcher_available,
                    engine_ready: dispatcher_available,
                    installed_system_status: "not_verified",
                    capabilities,
                },
            )
        }
        Some("capabilities") => write_json(&mut stdout, &capabilities()),
        Some("execute") => execute(io::stdin().lock(), &mut stdout),
        _ => return usage(),
    };
    if result.is_err() || stdout.flush().is_err() {
        let _ = writeln!(io::stderr().lock(), "af-engine: unable to deliver response");
        return ExitCode::from(1);
    }
    ExitCode::SUCCESS
}

fn usage() -> ExitCode {
    let _ = writeln!(
        io::stderr().lock(),
        "Usage: af-engine [--version|version|diagnostics|capabilities|execute]"
    );
    ExitCode::from(2)
}

fn write_identity(stdout: &mut impl Write) -> io::Result<()> {
    writeln!(
        stdout,
        "af-engine product={} engine_version={} protocol_version={} target={} source_revision={}",
        VERSION.product,
        VERSION.engine_version,
        VERSION.protocol_version,
        VERSION.target,
        VERSION.source_revision,
    )
}

fn execute(stdin: impl Read, stdout: &mut impl Write) -> io::Result<()> {
    let mut input = Vec::new();
    let response = match stdin
        .take((MAX_REQUEST_BYTES + 1) as u64)
        .read_to_end(&mut input)
    {
        Ok(_) => match decode_request(&input) {
            Ok(request) => dispatch(request),
            Err(response) => response,
        },
        Err(_) => Response::error(None, ErrorCode::InternalError),
    };

    let bytes = match encode_json(&response) {
        Ok(bytes) => bytes,
        Err(code) => {
            let error = Response::error(response.request_id().map(str::to_owned), code);
            encode_json(&error).map_err(|_| io::Error::other("unable to encode error response"))?
        }
    };
    stdout.write_all(&bytes)
}

fn write_json(stdout: &mut impl Write, value: &impl Serialize) -> io::Result<()> {
    let bytes = encode_json(value).map_err(|_| io::Error::other("unable to encode response"))?;
    stdout.write_all(&bytes)
}

fn encode_json(value: &impl Serialize) -> Result<Vec<u8>, ErrorCode> {
    let mut bytes = serde_json::to_vec(value).map_err(|_| ErrorCode::InternalError)?;
    if bytes.len() >= MAX_RESPONSE_BYTES {
        return Err(ErrorCode::ResponseTooLarge);
    }
    bytes.push(b'\n');
    Ok(bytes)
}
