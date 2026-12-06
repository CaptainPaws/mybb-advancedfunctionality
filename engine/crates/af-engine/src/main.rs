use std::{env, process::ExitCode};

use afe_core::{ENGINE_VERSION, PRODUCT_ID};
use afe_protocol::PROTOCOL_VERSION;

fn main() -> ExitCode {
    let mut args = env::args_os().skip(1);
    match args.next() {
        None => {}
        Some(arg) if arg == "--version" && args.next().is_none() => {}
        Some(_) => {
            eprintln!("Usage: af-engine [--version]");
            return ExitCode::from(2);
        }
    }

    println!(
        "af-engine product={PRODUCT_ID} engine_version={ENGINE_VERSION} protocol_version={PROTOCOL_VERSION} target={} source_revision={}",
        env!("AFE_BUILD_TARGET"),
        env!("AFE_BUILD_REVISION"),
    );
    ExitCode::SUCCESS
}
