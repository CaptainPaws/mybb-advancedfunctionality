use std::env;

fn main() {
    println!("cargo:rerun-if-changed=build.rs");
    println!("cargo:rerun-if-env-changed=AFE_SOURCE_REVISION");

    let target = env::var("TARGET").expect("Cargo must provide TARGET");
    println!("cargo:rustc-env=AFE_BUILD_TARGET={target}");

    let revision = match env::var("AFE_SOURCE_REVISION") {
        Ok(revision)
            if revision.len() == 40 && revision.bytes().all(|byte| byte.is_ascii_hexdigit()) =>
        {
            revision.to_ascii_lowercase()
        }
        Err(env::VarError::NotPresent) => "unknown".to_owned(),
        _ => panic!("AFE_SOURCE_REVISION must be a full 40-character Git commit SHA"),
    };
    println!("cargo:rustc-env=AFE_BUILD_REVISION={revision}");
}
