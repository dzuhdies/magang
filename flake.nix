{
  description = "Laravel internship app development environment, PHP extensions, and k6 load-testing tools";

  inputs = {
    nixpkgs.url = "github:NixOS/nixpkgs/nixos-unstable";
  };

  outputs = { self, nixpkgs }:
    let
      systems = [
        "x86_64-linux"
        "aarch64-linux"
      ];

      forAllSystems = nixpkgs.lib.genAttrs systems;

      mkPhp = pkgs:
        pkgs.php83.buildEnv {
          extensions = ({ enabled, all }: enabled ++ (with all; [
            bcmath
            exif
            gd
            intl
            mbstring
            pcntl
            pdo_mysql
            pdo_pgsql
            pdo_sqlite
            pgsql
            redis
            sqlite3
            zip
          ]));
          extraConfig = ''
            memory_limit = 512M
            upload_max_filesize = 50M
            post_max_size = 50M
            max_execution_time = 300
            date.timezone = Asia/Jakarta
          '';
        };
    in
    {
      packages = forAllSystems (system:
        let
          pkgs = import nixpkgs { inherit system; };
          php = mkPhp pkgs;
        in
        {
          default = php;
          php = php;
          k6 = pkgs.k6;
        });

      devShells = forAllSystems (system:
        let
          pkgs = import nixpkgs { inherit system; };
          php = mkPhp pkgs;
        in
        {
          default = pkgs.mkShell {
            packages = [
              php
              pkgs.php83Packages.composer
              pkgs.k6
              pkgs.nodejs_22
              pkgs.postgresql_16
              pkgs.mariadb
              pkgs.redis
              pkgs.git
              pkgs.curl
              pkgs.unzip
              pkgs.zip
            ];

            shellHook = ''
              echo "Magang BPS dev shell"
              echo "  PHP:      $(php -v | head -n 1)"
              echo "  Composer: $(composer --version 2>/dev/null | head -n 1)"
              echo "  k6:       $(k6 version 2>/dev/null | head -n 1)"
              echo "  Node:     $(node --version 2>/dev/null)"
              echo "  Postgres: $(postgres --version 2>/dev/null)"
              echo ""
              echo "Run load tests with: ./tests/load/run.sh <scenario>"
            '';
          };
        });
    };
}
